<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationResumeCondition;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentWakingWork;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Agent\DBAIConversationDelegationBatchModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Infrastructure\Services\Service;
use Psr\Log\LogLevel;
use RuntimeException;
use Throwable;

/**
 * The shared question: does anything still run whose end will wake this conversation? A sub-agent run that resumes it
 * ({@see \DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService::hasUnfinishedSubAgentRunThatResumesParent()})
 * OR, for a root only, an unreported background job with `delivery = RESUME` (one indexed read). "Unreported" rather
 * than "running": a job that ended and still saves keeps waking. After the report the waiting signal row carries the
 * question on. Asked by the release after an answered turn, the purpose close, the idle check of a turn, the short wait
 * and the offer of `wait_for_sub_agents`.
 */
class AgentWakingWorkService extends Service
{
    use AITraceLogTrait;

    /** @var string The alias of the job table inside {@see buildHasUnfinishedWorkThatWakesSql()} */
    public const string WAKING_JOB_ALIAS = 'wakingBackgroundJob';

    /** @var string The alias of a child conversation inside {@see buildHasUnfinishedWorkThatWakesSql()} */
    public const string WAKING_CHILD_ALIAS = 'wakingChild';


    /**
     * Whether anything still runs whose end will wake this conversation. A child conversation asks only for its sub-agents.
     *
     * @throws Throwable
     */
    public function hasUnfinishedWorkThatWakes(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        if ($this->isRootConversation($conversation) && $this->jobsService()->hasUnreportedResumingJobOfRootConversation($conversation)) {
            return true;
        }
        return $this->runClaimsService()->hasUnfinishedSubAgentRunThatResumesParent($conversation);
    }

    /**
     * {@see hasUnfinishedWorkThatWakesWithoutThrowing()} for the checked stop and its plan note, which wait for that
     * work: a job still running past its deadline plus the reaper's grace no longer counts
     * ({@see AgentBackgroundJobsService::hasUnreportedResumingJobWithinItsDeadlineOfRootConversation()}), so a stalled
     * reaper or worker suspends the check no longer than that. The other readers keep the job until it is reported.
     */
    public function hasUnfinishedWorkThatWakesWithinItsDeadlineWithoutThrowing(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        try {
            if ($this->isRootConversation($conversation) && $this->jobsService()->hasUnreportedResumingJobWithinItsDeadlineOfRootConversation($conversation)) {
                return true;
            }
            return $this->runClaimsService()->hasUnfinishedSubAgentRunThatResumesParent($conversation);
        } catch (Throwable $readFailure) {
            $this->logReadFailure($readFailure, $conversation);
            return false;
        }
    }

    /** {@see hasUnfinishedWorkThatWakes()}; a failed read is logged and answers false (the release paths must not throw). */
    public function hasUnfinishedWorkThatWakesWithoutThrowing(AIConversation $conversation): bool
    {
        try {
            return $this->hasUnfinishedWorkThatWakes($conversation);
        } catch (Throwable $readFailure) {
            $this->logReadFailure($readFailure, $conversation);
            return false;
        }
    }

    /**
     * The same as information: for "Still running", the answer of `wait_for_sub_agents`, the state note. The jobs are
     * the root's unreported ones whose end wakes it, oldest first; a child gets none.
     *
     * @throws Throwable
     */
    public function findWakingWork(AIConversation $conversation): AgentWakingWork
    {
        if (!isset($conversation->id)) {
            return AgentWakingWork::create(false, AgentBackgroundJobs::newInstance());
        }
        $wakingBackgroundJobs = AgentBackgroundJobs::newInstance();
        if ($this->isRootConversation($conversation)) {
            foreach ($this->jobsService()->findUnreportedJobsOfRootConversation($conversation)->getElements() as $unreportedJob) {
                if ($unreportedJob->resumesConversation()) {
                    $wakingBackgroundJobs->add($unreportedJob);
                }
            }
        }
        return AgentWakingWork::create($this->runClaimsService()->hasUnfinishedSubAgentRunThatResumesParent($conversation), $wakingBackgroundJobs);
    }

    /**
     * A raw SQL condition "has waking work" over a column holding a conversation id (for passes over many rows):
     * an unreported job with `delivery = RESUME` whose root is that conversation, OR a sub-agent of it with an
     * unfinished run that resumes it — the condition of
     * {@see AIConversationRunClaimsService::hasUnfinishedSubAgentRunThatResumesParent()} as a correlated subquery (keep
     * the two in step). Every value is a quoted literal of a constant: the fragment carries no placeholder.
     * Identifiers stand in backticks like every raw statement of the package; on PostgreSQL the framework's
     * {@see \DDD\Domain\Base\Repo\DB\Dialect\Runtime\BacktickQuoteMiddleware} turns them into double quotes.
     *
     * @param string $conversationIdSql The SQL expression of the conversation id (identifiers in backticks)
     */
    public function buildHasUnfinishedWorkThatWakesSql(string $conversationIdSql): string
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        $jobAlias = self::WAKING_JOB_ALIAS;
        $childAlias = self::WAKING_CHILD_ALIAS;
        $delegateCallAlias = $childAlias . 'DelegateCall';
        $deadlineAlias = $childAlias . 'Deadline';
        $delegateCallStatusSql = $sqlDialect->jsonFieldText("`{$delegateCallAlias}`.`toolCall`", 'status');
        $notifiesParentWithoutResumingSql = $sqlDialect->jsonText(
            "`{$delegateCallAlias}`.`delegationResults`",
            JsonPath::fromKeys('subAgent', 'notifiesParentWithoutResuming')
        );
        $unfinishedRunStatesSql = $this->buildQuotedList(AIConversationRunClaimsService::SUB_AGENT_UNFINISHED_RUN_STATES);
        $endedCallStatusesSql = $this->buildQuotedList([AIConversationMessage::STATUS_COMPLETED, AIConversationMessage::STATUS_FAILED]);
        $conditionSql = '(EXISTS (SELECT 1 FROM `' . DBAgentBackgroundJobModel::getTableName() . "` `{$jobAlias}`"
            . " WHERE `{$jobAlias}`.`rootConversationId` = {$conversationIdSql} AND `{$jobAlias}`.`reportedAt` IS NULL"
            . " AND `{$jobAlias}`.`delivery` = " . $this->quoteLiteral(AgentBackgroundJob::DELIVERY_RESUME) . ')'
            . ' OR EXISTS (SELECT 1 FROM `' . DBAIConversationModel::getTableName() . "` `{$childAlias}`"
            . ' LEFT JOIN `' . DBAIConversationMessageModel::getTableName() . "` `{$delegateCallAlias}` ON `{$delegateCallAlias}`.`id` = `{$childAlias}`.`delegatedFromMessageId`"
            . ' LEFT JOIN `' . DBAIConversationDelegationBatchModel::getTableName() . "` `{$deadlineAlias}` ON `{$deadlineAlias}`.`id` = `{$childAlias}`.`delegationBatchId`"
            . " WHERE `{$childAlias}`.`rootConversationId` = {$conversationIdSql} AND `{$childAlias}`.`id` <> {$conversationIdSql}"
            . " AND `{$childAlias}`.`delegatedFromMessageId` IS NOT NULL AND `{$childAlias}`.`runState` IN ({$unfinishedRunStatesSql})"
            . " AND NOT (`{$childAlias}`.`runState` = " . $this->quoteLiteral(AIConversationRunState::IDLE) . " AND `{$childAlias}`.`delegationBatchId` IS NULL"
            . " AND COALESCE({$delegateCallStatusSql}, '') IN ({$endedCallStatusesSql}))"
            . " AND COALESCE({$notifiesParentWithoutResumingSql}, 'false') <> 'true'"
            . " AND COALESCE(`{$deadlineAlias}`.`delegateWakeCondition`, '') <> " . $this->quoteLiteral(AIConversationDelegationResumeCondition::BACKGROUND)
            . '))';
        return $conditionSql;
    }

    /** `$value` as an SQL string literal of the connection in use. */
    protected function quoteLiteral(string $value): string
    {
        return EntityManagerFactory::getInstance()->getConnection()->quote($value);
    }

    /**
     * @param string[] $values
     * @return string The values as a comma-separated list of quoted literals
     */
    protected function buildQuotedList(array $values): string
    {
        $quotedValues = [];
        foreach ($values as $value) {
            $quotedValues[] = $this->quoteLiteral((string)$value);
        }
        return implode(', ', $quotedValues);
    }

    /** Whether the conversation is the root of its delegation tree (background jobs belong to roots only). */
    protected function isRootConversation(AIConversation $conversation): bool
    {
        $rootConversationId = $conversation->rootConversationId ?? null;
        return $rootConversationId === null || (int)$rootConversationId === (int)($conversation->id ?? 0);
    }

    /** A failed read of the fail-soft variant goes to the issues log. */
    protected function logReadFailure(Throwable $readFailure, AIConversation $conversation): void
    {
        /** @var IssuesLogService $issuesLogService */
        $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
        $issuesLogService->logThrowable(
            new RuntimeException('Background jobs: the waking work of a conversation could not be read — ' . $readFailure->getMessage(), 0, $readFailure),
            LogLevel::WARNING,
            ['conversationId' => $conversation->id ?? null]
        );
        $this->aiTrace('backgroundJob.wakingWorkReadFailed', ['conversationId' => $conversation->id ?? null, 'error' => $readFailure->getMessage()]);
    }

    protected function jobsService(): AgentBackgroundJobsService
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        return $agentBackgroundJobsService;
    }

    protected function runClaimsService(): AIConversationRunClaimsService
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        return $aIConversationRunClaimsService;
    }
}
