<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\BackgroundJobs;

use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\StopBackgroundJobTool;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobAdmission;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobReading;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobStart;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Exceptions\Conversations\AgentBackgroundJobRefusedException;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\MessageHandlers\BackgroundJobs\AgentBackgroundJobCheckMessage;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJob;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobs;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use Doctrine\DBAL\Connection;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Throwable;

/**
 * The background jobs of conversations: admission, start, observation, the one end, stops and the reads of the other
 * lanes. The only writer of {@see AgentBackgroundJob} rows (with the rights lifted, the transitions by conditional
 * UPDATEs on `state` and `reportedAt`). Configuration `AI.backgroundJobs` (`config/app/AI/backgroundJobs.php`).
 *
 * Every statement that changes a row is one conditional UPDATE whose WHERE excludes the target value (a matched row
 * is a changed row on MariaDB and PostgreSQL); the affected-row count says who won. Moments are written and compared
 * with second precision (`Y-m-d H:i:s`), so the chain fence on `nextCheckAt` compares equal values on both engines.
 * Each statement is a protected method: a test double replaces the rows with memory.
 *
 * @method AgentBackgroundJob|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentBackgroundJobs findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBAgentBackgroundJob getEntityRepoClassInstance()
 * @method DBAgentBackgroundJobs getEntitySetRepoClassInstance()
 */
class AgentBackgroundJobsService extends EntitiesService
{
    use AITraceLogTrait;

    public const string DEFAULT_ENTITY_CLASS = AgentBackgroundJob::class;

    /** @var string The configuration of the background jobs */
    public const string CONFIG_PATH = 'AI.backgroundJobs';

    public const int DEFAULT_DETACH_WINDOW_SECONDS = 30;

    /**
     * @var int The window a later call of a step still gets when the calls before it used up the step's window: a fast
     * result (a short command, a small document) still lands in its own row
     */
    public const int MIN_DETACH_WINDOW_SECONDS_OF_A_LATER_CALL = 3;
    public const int DEFAULT_MAX_RUN_SECONDS = 3600;
    public const int DEFAULT_MAX_UNREPORTED_JOBS_PER_CONVERSATION = 8;
    public const int DEFAULT_TIMER_MAX_OPEN_PER_CONVERSATION = 3;
    public const int DEFAULT_TIMER_MAX_WAKE_UPS_WITHOUT_OWNER_MESSAGE = 10;
    public const int DEFAULT_OUTCOME_COLLECT_GRACE_SECONDS = 120;
    public const int DEFAULT_OVERDUE_CHECK_GRACE_SECONDS = 60;
    public const int DEFAULT_SCHEDULED_RUN_MAX_JOBS_PER_RUN = 20;

    /** @var int Jobs a root starts since the owner's newest message when `AI.backgroundJobs.maxJobsPerOwnerTurn` is not set */
    public const int DEFAULT_MAX_JOBS_PER_OWNER_TURN = 50;

    /** @var int At most this many rows per reaper pass */
    public const int REAPER_PASS_ROW_LIMIT = 200;

    /** The least time a job with a due time keeps after it before its deadline, whatever the longest run says. */
    public const int DEADLINE_GRACE_AFTER_DUE_SECONDS = 300;

    /** @var string The format of a stored moment (second precision on both engines) */
    public const string MOMENT_FORMAT = 'Y-m-d H:i:s';

    /** @var int The longest live note the row keeps */
    public const int LIVE_NOTE_MAX_LENGTH = 255;

    /**
     * Asked before the start: may this call create a job or be detached into one? Writes nothing. The refusals are
     * checked in the order of {@see AgentBackgroundJobAdmission::REFUSAL_REASONS}.
     *
     * @param AgentToolCallProvenance|null $agentToolCallProvenance The call's provenance; null refuses (NO_STORED_CONVERSATION)
     * @param string $kind The provider's kind
     * @param bool $detachesRunningCall true: a running call would be detached (refused in a sub-agent and on a synchronous
     *        drive); false: an explicit start (`background: true`, `wake_me`)
     * @throws InternalErrorException Two providers declare the same kind
     * @throws \Doctrine\DBAL\Exception
     */
    public function decideAdmission(?AgentToolCallProvenance $agentToolCallProvenance, string $kind, bool $detachesRunningCall): AgentBackgroundJobAdmission
    {
        if ($agentToolCallProvenance === null || $agentToolCallProvenance->isDirectCallWithoutAgent
            || $agentToolCallProvenance->isEvalHarnessCall || $agentToolCallProvenance->conversationId === null
            || $agentToolCallProvenance->getTreeRootConversationIdForToolCall() === null) {
            return $this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION);
        }
        // a scheduled run may start jobs and waits for them before it reports; the number of jobs one run starts is capped, so a
        // chain "a job ends, the strand starts the next job" ends without an owner who could stop it
        if ($agentToolCallProvenance->scheduleId !== null
            && $this->countJobsOfRootConversationId((int)$agentToolCallProvenance->getTreeRootConversationIdForToolCall()) >= $this->getScheduledRunMaxJobsPerRun()) {
            return $this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_SCHEDULE_RUN);
        }
        // an interactive conversation has no run cap: every stretch a job end opens gets fresh steps, so a model that
        // keeps setting wake-ups or jobs ran on without its owner; the jobs since the owner's newest message are capped
        if ($this->countJobsStartedSinceNewestOwnerMessage((int)$agentToolCallProvenance->getTreeRootConversationIdForToolCall()) >= $this->getMaxJobsPerOwnerTurn()) {
            return $this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_OWNER_TURN_JOBS);
        }
        if ($detachesRunningCall && $agentToolCallProvenance->isInDelegationChild()) {
            return $this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_DELEGATION_CHILD);
        }
        if ($detachesRunningCall && $this->findRunTokenOfConversationId((int)$agentToolCallProvenance->conversationId) === null) {
            return $this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_SYNCHRONOUS_DRIVE);
        }
        if ($this->providersService()->findProviderOfKind($kind) === null) {
            return $this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_PROVIDER_MISSING, $kind);
        }
        if ($this->countUnreportedJobsOfRootConversationId((int)$agentToolCallProvenance->getTreeRootConversationIdForToolCall()) >= $this->getMaxUnreportedJobsPerConversation()) {
            return $this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_TOO_MANY_JOBS);
        }
        return AgentBackgroundJobAdmission::admitted();
    }

    /**
     * The text a refused call answers with, by reason (English, read by the model).
     *
     * @param string $refusalReason One of {@see AgentBackgroundJobAdmission::REFUSAL_REASONS}
     * @param string|null $kind The kind of the refused job (named by PROVIDER_MISSING)
     */
    public function buildRefusalText(string $refusalReason, ?string $kind = null): string
    {
        return match ($refusalReason) {
            AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION
                => 'Not run in the background: this call does not belong to a stored conversation, so the end of a background job could not be reported to you.',
            AgentBackgroundJobAdmission::REFUSAL_REASON_SCHEDULE_RUN
                => 'Not run in the background: this scheduled run has started ' . $this->getScheduledRunMaxJobsPerRun() . ' background jobs already. '
                . 'Do the rest in the foreground, or report what is left for the next run.',
            AgentBackgroundJobAdmission::REFUSAL_REASON_OWNER_TURN_JOBS
                => 'Not started: this conversation started ' . $this->getMaxJobsPerOwnerTurn() . ' background jobs and wake-ups since the owner\'s last message. '
                . 'Tell the owner where things stand and what is still open; work that repeats belongs in a scheduled task.',
            AgentBackgroundJobAdmission::REFUSAL_REASON_DELEGATION_CHILD
                => 'Not detached: a sub-agent waits for its calls in the foreground. Work that may outlast this run can be started explicitly in the background; it then belongs to the main conversation.',
            AgentBackgroundJobAdmission::REFUSAL_REASON_SYNCHRONOUS_DRIVE
                => 'Not detached: this conversation runs without a background worker, so the call is waited for in the foreground.',
            AgentBackgroundJobAdmission::REFUSAL_REASON_PROVIDER_MISSING
                => 'Not run in the background: background jobs of the kind "' . (string)$kind . '" are not installed here.',
            AgentBackgroundJobAdmission::REFUSAL_REASON_TOO_MANY_JOBS
                => 'Not run in the background: ' . $this->getMaxUnreportedJobsPerConversation() . ' background jobs of this conversation have not ended and been reported yet. '
                . 'Wait for one to end, or stop one with ' . StopBackgroundJobTool::NAME . '.',
            default => 'Not run in the background.',
        };
    }

    /**
     * Creates the row (state RUNNING) and schedules the first check. Inside the claim-fenced write of the calling
     * conversation: root not deleted, the limit counted, INSERT, commit; then the trace line, the first check message
     * (only with a run token and a provider observed by reading), the realtime signal and
     * {@see AIConversation::noteBackgroundJobStarted()}. Without a check message the row carries no `nextCheckAt`
     * (the synchronous drive waits for the job itself; the reaper ends it at its deadline).
     *
     * @throws AgentBackgroundJobRefusedException The admission was refused (carries the {@see AgentBackgroundJobAdmission})
     * @throws AgentRunClaimLostException The turn was stopped in the meantime: the provider cancels the work at once
     * @throws Throwable
     */
    public function startJob(AgentToolCallProvenance $agentToolCallProvenance, AgentBackgroundJobStart $agentBackgroundJobStart): AgentBackgroundJob
    {
        $agentBackgroundJobAdmission = $this->decideAdmission($agentToolCallProvenance, $agentBackgroundJobStart->kind, false);
        if (!$agentBackgroundJobAdmission->isAdmitted) {
            throw new AgentBackgroundJobRefusedException($agentBackgroundJobAdmission);
        }
        $callingConversationId = (int)$agentToolCallProvenance->conversationId;
        $rootConversationId = (int)$agentToolCallProvenance->getTreeRootConversationIdForToolCall();
        $runToken = $this->findRunTokenOfConversationId($callingConversationId);
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->rootConversationId = $rootConversationId;
        $agentBackgroundJob->startedByConversationId = $callingConversationId;
        $agentBackgroundJob->toolCallMessageId = $agentToolCallProvenance->getToolCallOriginMessageId();
        $agentBackgroundJob->toolCallId = $this->cutText($agentToolCallProvenance->toolCallId, 128);
        $agentBackgroundJob->toolName = $this->cutText($agentToolCallProvenance->toolName, 128);
        $agentBackgroundJob->accountId = $agentToolCallProvenance->getConversationOwnerAccountIdOrAuthAccountId(AuthService::instance()->getAccount()?->id);
        $agentBackgroundJob->agentSpaceId = $agentToolCallProvenance->agentSpaceId;
        $agentBackgroundJob->workspaceKey = $this->cutText($agentBackgroundJobStart->workspaceKey ?? $agentToolCallProvenance->workspaceKey, 255);
        $observedByCheckMessages = $runToken !== null && $this->isKindObservedByReading($agentBackgroundJobStart->kind);
        $this->insertJobInFencedWrite(
            $this->buildBareConversation($callingConversationId),
            $runToken,
            $agentBackgroundJob,
            $agentBackgroundJobStart,
            $observedByCheckMessages
        );
        $this->afterJobStarted($agentBackgroundJob, $observedByCheckMessages);
        $agentToolCallProvenance->conversation?->noteBackgroundJobStarted();
        return $agentBackgroundJob;
    }

    /**
     * A start without a tool call (a resumption, the admin). Checks only "not deleted" and the limit.
     *
     * @throws AgentBackgroundJobRefusedException The root is deleted or holds too many unreported jobs
     * @throws Throwable
     */
    public function startJobOfConversation(AIConversation $rootConversation, AgentBackgroundJobStart $agentBackgroundJobStart): AgentBackgroundJob
    {
        if (!isset($rootConversation->id)) {
            throw new AgentBackgroundJobRefusedException($this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION));
        }
        $rootConversationId = (int)$rootConversation->id;
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->rootConversationId = $rootConversationId;
        $agentBackgroundJob->startedByConversationId = $rootConversationId;
        $agentBackgroundJob->toolCallMessageId = null;
        $agentBackgroundJob->toolCallId = null;
        $agentBackgroundJob->toolName = null;
        $agentBackgroundJob->accountId = isset($rootConversation->accountId) ? $rootConversation->accountId : null;
        $agentBackgroundJob->agentSpaceId = isset($rootConversation->agentSpaceId) ? $rootConversation->agentSpaceId : null;
        $agentBackgroundJob->workspaceKey = $this->cutText($agentBackgroundJobStart->workspaceKey, 255);
        $observedByCheckMessages = $this->isKindObservedByReading($agentBackgroundJobStart->kind);
        $this->insertJobInFencedWrite($this->buildBareConversation($rootConversationId), null, $agentBackgroundJob, $agentBackgroundJobStart, $observedByCheckMessages);
        $this->afterJobStarted($agentBackgroundJob, $observedByCheckMessages);
        $rootConversation->noteBackgroundJobStarted();
        return $agentBackgroundJob;
    }

    /**
     * One check of a job ({@see \DDD\Domain\AI\MessageHandlers\BackgroundJobs\AgentBackgroundJobCheckHandler}): nothing
     * before {@see AgentBackgroundJob::$nextCheckAt} or after the end; claims the chain by a conditional UPDATE on
     * `nextCheckAt = $expectedNextCheckAt`, reads the provider, stores the reading and schedules the next check, or ends
     * the job ({@see endJob()}).
     *
     * @param string $expectedNextCheckAt `Y-m-d H:i:s` of the nextCheckAt the message was sent for (an outrun chain ends here)
     * @throws Throwable
     */
    public function checkJob(AgentBackgroundJob $agentBackgroundJob, string $expectedNextCheckAt): void
    {
        $now = $this->createNow();
        $nextCheckAt = $agentBackgroundJob->nextCheckAt ?? null;
        if (!$agentBackgroundJob->isRunning() || $nextCheckAt === null || $now->getTimestamp() < $nextCheckAt->getTimestamp()) {
            // an unrouted message runs at once in the dispatching process: it finds itself before nextCheckAt
            return;
        }
        if (!$this->claimCheckChain($agentBackgroundJob, $expectedNextCheckAt, $now)) {
            return;
        }
        $agentBackgroundJob->checkCount = ($agentBackgroundJob->checkCount ?? 0) + 1;
        $agentBackgroundJob->lastCheckedAt = $now;
        $this->actAsAccountOfJob($agentBackgroundJob);
        $agentBackgroundJobProvider = $this->providersService()->findProviderOfKind((string)$agentBackgroundJob->kind);
        if ($agentBackgroundJobProvider === null) {
            $agentBackgroundJob->liveNote = 'no installed module knows background jobs of the kind "' . $agentBackgroundJob->kind . '"';
            $this->endJob($agentBackgroundJob, AgentBackgroundJob::STATE_LOST);
            return;
        }
        if ($now->getTimestamp() > $agentBackgroundJob->deadlineAt->getTimestamp()) {
            $this->endJobPastItsDeadline($agentBackgroundJobProvider, $agentBackgroundJob);
            return;
        }
        $agentBackgroundJobReading = $agentBackgroundJobProvider->readState($agentBackgroundJob);
        if ($agentBackgroundJobReading->hasEnded()) {
            $this->assertIsEndState((string)$agentBackgroundJobReading->endState, $agentBackgroundJob);
            if ($agentBackgroundJobReading->note !== null) {
                $agentBackgroundJob->liveNote = $this->cutText($agentBackgroundJobReading->note, self::LIVE_NOTE_MAX_LENGTH);
            }
            $this->endJob($agentBackgroundJob, (string)$agentBackgroundJobReading->endState);
            return;
        }
        $delaySeconds = static::chooseNextCheckDelaySeconds((int)$agentBackgroundJob->checkCount, $agentBackgroundJobReading, $now);
        $followingCheckAt = $this->createMomentAfter($now, $delaySeconds);
        $liveStatus = $agentBackgroundJobReading->isWaitingForHost() ? AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST : AgentBackgroundJob::LIVE_STATUS_RUNNING;
        $liveNote = $this->cutText($agentBackgroundJobReading->note, self::LIVE_NOTE_MAX_LENGTH);
        if (!$this->storeReadingAndNextCheck($agentBackgroundJob, $expectedNextCheckAt, $liveStatus, $liveNote, $followingCheckAt)) {
            // a stop ended the job, or the reaper moved the chain on meanwhile
            return;
        }
        $agentBackgroundJob->liveStatus = $liveStatus;
        $agentBackgroundJob->liveNote = $liveNote;
        $agentBackgroundJob->nextCheckAt = $followingCheckAt;
        $this->aiTrace('backgroundJob.checked', [
            'agentBackgroundJobId' => $agentBackgroundJob->id ?? null,
            'checkCount' => $agentBackgroundJob->checkCount,
            'liveStatus' => $liveStatus,
            'nextCheckInSeconds' => $delaySeconds,
        ]);
        $this->dispatchCheckMessage($agentBackgroundJob, $followingCheckAt, $delaySeconds);
    }

    /**
     * The step of the next check: index `min($checkCount, 3)` of
     * {@see AgentBackgroundJobCheckMessage::CHECK_DELAYS_SECONDS} (2, 5, 10, then 30 s for good). A reading that names
     * `nextCheckNotBefore` takes the largest step not beyond it (at least the shortest); a job that waits for the host is
     * checked again in the shortest step.
     *
     * @param int $checkCount The checks made so far, this one included
     */
    public static function chooseNextCheckDelaySeconds(int $checkCount, AgentBackgroundJobReading $agentBackgroundJobReading, DateTime $now): int
    {
        $checkDelaysSeconds = AgentBackgroundJobCheckMessage::CHECK_DELAYS_SECONDS;
        $shortestDelaySeconds = $checkDelaysSeconds[0];
        if ($agentBackgroundJobReading->isWaitingForHost()) {
            return $shortestDelaySeconds;
        }
        $nextCheckNotBefore = $agentBackgroundJobReading->nextCheckNotBefore;
        if ($nextCheckNotBefore !== null) {
            $secondsUntilNotBefore = $nextCheckNotBefore->getTimestamp() - $now->getTimestamp();
            $chosenDelaySeconds = $shortestDelaySeconds;
            foreach ($checkDelaysSeconds as $checkDelaySeconds) {
                if ($checkDelaySeconds <= $secondsUntilNotBefore) {
                    $chosenDelaySeconds = $checkDelaySeconds;
                }
            }
            return $chosenDelaySeconds;
        }
        return $checkDelaysSeconds[min(max(0, $checkCount), count($checkDelaysSeconds) - 1)];
    }

    /**
     * After a check that failed ({@see \DDD\Domain\AI\MessageHandlers\BackgroundJobs\AgentBackgroundJobCheckHandler}):
     * the next check in the longest step, conditional on the chain the failed message held (`nextCheckAt` still the
     * expected moment, the job RUNNING). A chain another check moved on meanwhile is left alone; the reaper redispatches
     * a check that got lost all the same.
     *
     * @return bool Whether the next check was scheduled
     * @throws Throwable
     */
    public function rescheduleCheckAfterFailure(AgentBackgroundJob $agentBackgroundJob, string $expectedNextCheckAt): bool
    {
        $checkDelaysSeconds = AgentBackgroundJobCheckMessage::CHECK_DELAYS_SECONDS;
        $longestDelaySeconds = $checkDelaysSeconds[count($checkDelaysSeconds) - 1];
        $followingCheckAt = $this->createMomentAfter($this->createNow(), $longestDelaySeconds);
        if (!$this->moveNextCheck($agentBackgroundJob, $expectedNextCheckAt, $followingCheckAt)) {
            return false;
        }
        $agentBackgroundJob->nextCheckAt = $followingCheckAt;
        $this->dispatchCheckMessage($agentBackgroundJob, $followingCheckAt, $longestDelaySeconds);
        return true;
    }

    /**
     * Reaper: running jobs whose check is overdue by more than `overdueCheckGraceSeconds` get `nextCheckAt = now`
     * (conditional on the old value) and a check message without delay. At most 200 rows per pass.
     *
     * @return int The jobs whose check was dispatched again
     * @throws Throwable
     */
    public function redispatchOverdueChecks(): int
    {
        $now = $this->createNow();
        $overdueBefore = $this->createMomentAfter($now, -$this->getOverdueCheckGraceSeconds());
        $redispatchedCount = 0;
        foreach ($this->findRunningJobsWithCheckOverdueBefore($overdueBefore, self::REAPER_PASS_ROW_LIMIT)->getElements() as $overdueJob) {
            try {
                if (!$this->moveNextCheck($overdueJob, $this->formatMoment($overdueJob->nextCheckAt), $now)) {
                    continue;
                }
                $overdueJob->nextCheckAt = $now;
                $this->actAsAccountOfJob($overdueJob);
                $this->dispatchCheckMessage($overdueJob, $now, 0);
                $redispatchedCount++;
            } catch (Throwable $redispatchFailure) {
                $this->logFailure($redispatchFailure, 'the overdue check of a background job was not dispatched again', $overdueJob);
            }
        }
        return $redispatchedCount;
    }

    /**
     * Reaper: running jobs of providers that report themselves (`nextCheckAt IS NULL`) past their deadline end TIMED_OUT
     * and are cancelled ({@see endJobPastItsDeadline()}); a job whose kind no provider knows ends LOST. At most 200 rows
     * per pass.
     *
     * @return int The jobs ended
     * @throws Throwable
     */
    public function endJobsPastDeadline(): int
    {
        $endedCount = 0;
        foreach ($this->findRunningUncheckedJobsPastDeadline($this->createNow(), self::REAPER_PASS_ROW_LIMIT)->getElements() as $pastDeadlineJob) {
            try {
                $this->actAsAccountOfJob($pastDeadlineJob);
                $agentBackgroundJobProvider = $this->providersService()->findProviderOfKind((string)$pastDeadlineJob->kind);
                if ($agentBackgroundJobProvider === null) {
                    $pastDeadlineJob->liveNote = 'no installed module knows background jobs of the kind "' . $pastDeadlineJob->kind . '"';
                    $endedCount += $this->endJob($pastDeadlineJob, AgentBackgroundJob::STATE_LOST) ? 1 : 0;
                    continue;
                }
                $endedCount += $this->endJobPastItsDeadline($agentBackgroundJobProvider, $pastDeadlineJob) ? 1 : 0;
            } catch (Throwable $endFailure) {
                $this->logFailure($endFailure, 'a background job past its deadline was not ended', $pastDeadlineJob);
            }
        }
        return $endedCount;
    }

    /**
     * The end of a job past its deadline. The provider is read first: an end it reads counts before the deadline (a
     * wake-up whose check ran late because the check worker stood, a call whose outcome is stored), and the job ends
     * with that state. Otherwise the end is claimed TIMED_OUT first, so the provider's cancel sees the job as it ended
     * (state TIMED_OUT; the provider derives its reason from it), then the outcome and the report.
     *
     * @return bool false: a stop or another chain ended the job first, nothing was done
     * @throws Throwable
     */
    protected function endJobPastItsDeadline(AgentBackgroundJobProviderInterface $agentBackgroundJobProvider, AgentBackgroundJob $agentBackgroundJob): bool
    {
        $agentBackgroundJobReading = $this->readStateBeforeTheDeadlineEnd($agentBackgroundJobProvider, $agentBackgroundJob);
        if ($agentBackgroundJobReading !== null && $agentBackgroundJobReading->hasEnded()) {
            $this->assertIsEndState((string)$agentBackgroundJobReading->endState, $agentBackgroundJob);
            if ($agentBackgroundJobReading->note !== null) {
                $agentBackgroundJob->liveNote = $this->cutText($agentBackgroundJobReading->note, self::LIVE_NOTE_MAX_LENGTH);
            }
            return $this->endJob($agentBackgroundJob, (string)$agentBackgroundJobReading->endState);
        }
        if (!$this->claimEndOfJob($agentBackgroundJob, AgentBackgroundJob::STATE_TIMED_OUT)) {
            return false;
        }
        $this->cancelWorkOfJob($agentBackgroundJobProvider, $agentBackgroundJob);
        $this->collectAndStoreOutcomeOfEndedJob($agentBackgroundJob);
        $this->notificationsService()->notifyRootOfJobEnd($agentBackgroundJob);
        return true;
    }

    /**
     * One reading of the provider before a deadline end; a failed reading is logged and counts as running (the job then
     * times out as before).
     */
    protected function readStateBeforeTheDeadlineEnd(AgentBackgroundJobProviderInterface $agentBackgroundJobProvider, AgentBackgroundJob $agentBackgroundJob): ?AgentBackgroundJobReading
    {
        try {
            return $agentBackgroundJobProvider->readState($agentBackgroundJob);
        } catch (Throwable $readingFailure) {
            $this->logFailure($readingFailure, 'the reading before the deadline end of a background job failed', $agentBackgroundJob);
            return null;
        }
    }

    /**
     * The one way to the end, for the check and for providers that report themselves: claims the end by a conditional
     * UPDATE (`state = 'RUNNING'`), stores the given outcome or the collected one, then reports it
     * ({@see AgentBackgroundJobNotificationsService::notifyRootOfJobEnd()}).
     *
     * @param string $endState One of {@see AgentBackgroundJob::ENDED_STATES}
     * @param AgentBackgroundJobOutcome|null $agentBackgroundJobOutcome The outcome; null: collected from the provider
     * @return bool false: a stop or another chain ended the job first, nothing was done
     * @throws Throwable
     */
    public function endJob(AgentBackgroundJob $agentBackgroundJob, string $endState, ?AgentBackgroundJobOutcome $agentBackgroundJobOutcome = null): bool
    {
        if (!$this->claimEndOfJob($agentBackgroundJob, $endState)) {
            return false;
        }
        $this->collectAndStoreOutcomeOfEndedJob($agentBackgroundJob, $agentBackgroundJobOutcome);
        $this->notificationsService()->notifyRootOfJobEnd($agentBackgroundJob);
        return true;
    }

    /**
     * Step 1 of {@see endJob()}, also taken by the synchronous drive: `state = $endState`, `endedAt = now`,
     * `nextCheckAt = NULL` (and the in-memory live note) where the job is still RUNNING. Mirrors the change onto the job.
     *
     * @param string $endState One of {@see AgentBackgroundJob::ENDED_STATES}
     * @return bool false: a stop or another chain ended the job first
     * @throws Throwable
     */
    public function claimEndOfJob(AgentBackgroundJob $agentBackgroundJob, string $endState): bool
    {
        $this->assertIsEndState($endState, $agentBackgroundJob);
        $endedAt = $this->createNow();
        if (!$this->updateEndOfJob($agentBackgroundJob, $endState, $endedAt)) {
            return false;
        }
        $agentBackgroundJob->state = $endState;
        $agentBackgroundJob->endedAt = $endedAt;
        $agentBackgroundJob->nextCheckAt = null;
        $agentBackgroundJob->clearLiveStatusWhenEnded();
        $this->aiTrace('backgroundJob.ended', ['agentBackgroundJobId' => $agentBackgroundJob->id ?? null, 'state' => $endState]);
        return true;
    }

    /**
     * Step 2 of {@see endJob()}, repeatable (the reaper and the turn head collect a missing outcome later): the given
     * outcome, else the provider's {@see AgentBackgroundJobProviderInterface::collectOutcome()}; a provider that throws is logged
     * and the outcome says the result could not be collected. Stored as the job's `outcome` column.
     *
     * @throws Throwable The outcome could not be stored
     */
    public function collectAndStoreOutcomeOfEndedJob(AgentBackgroundJob $agentBackgroundJob, ?AgentBackgroundJobOutcome $agentBackgroundJobOutcome = null): AgentBackgroundJobOutcome
    {
        if ($agentBackgroundJobOutcome === null) {
            $agentBackgroundJobOutcome = $this->collectOutcomeFromProvider($agentBackgroundJob);
        }
        $agentBackgroundJob->outcome = $agentBackgroundJobOutcome;
        if ($this->storeOutcome($agentBackgroundJob)) {
            return $agentBackgroundJobOutcome;
        }
        // another collector stored first (the turn head and the reaper after the grace): its outcome is the job's, a
        // failed collection never replaces a stored result
        $storedOutcome = $this->findJobWithoutCache((int)$agentBackgroundJob->id)?->outcome ?? null;
        if ($storedOutcome instanceof AgentBackgroundJobOutcome) {
            $agentBackgroundJob->outcome = $storedOutcome;
            return $storedOutcome;
        }
        return $agentBackgroundJobOutcome;
    }

    /**
     * The exactly-once stamp of the report: `reportedAt`, `reportKind` where `reportedAt IS NULL`. Mirrors the change.
     *
     * @param string $reportKind One of {@see AgentBackgroundJob::REPORT_KINDS}
     * @return bool false: another report or a stop stamped first
     * @throws Throwable
     */
    public function stampJobReported(AgentBackgroundJob $agentBackgroundJob, string $reportKind, DateTime $reportedAt): bool
    {
        if (!$this->updateReportStamp($agentBackgroundJob, $reportKind, $reportedAt)) {
            return false;
        }
        $agentBackgroundJob->reportedAt = $reportedAt;
        $agentBackgroundJob->reportKind = $reportKind;
        $this->aiTrace('backgroundJob.reported', ['agentBackgroundJobId' => $agentBackgroundJob->id ?? null, 'reportKind' => $reportKind]);
        return true;
    }

    /**
     * `stop_background_job`: a conditional UPDATE (`state = RUNNING`, `reportedAt IS NULL`, the root's job) to CANCELLED,
     * `endedAt`, `reportedAt`, `reportKind = AGENT_STOP`; then the provider's cancel. No notification (the tool's answer
     * says it). A job that has ended and is not reported yet is left as it is (its outcome and its notification follow):
     * the job comes back with its end state and without a report stamp ({@see AgentBackgroundJob::isRunning()} false,
     * `reportedAt` null), and the tool answers that it ended and its report follows.
     *
     * @return AgentBackgroundJob|null The stopped (or already ended) job; null when no unreported job of this id belongs to the root
     * @throws Throwable
     */
    public function stopJobByAgent(AIConversation $rootConversation, int $agentBackgroundJobId): ?AgentBackgroundJob
    {
        if (!isset($rootConversation->id)) {
            return null;
        }
        $agentBackgroundJob = $this->findJobWithoutCache($agentBackgroundJobId);
        if ($agentBackgroundJob === null || (int)$agentBackgroundJob->rootConversationId !== (int)$rootConversation->id || $agentBackgroundJob->isReported()) {
            return null;
        }
        $stoppedAt = $this->createNow();
        if (!$agentBackgroundJob->isRunning() || !$this->updateStopByAgent($agentBackgroundJob, $stoppedAt)) {
            // ended before (or between the read and the statement): the end, its outcome and its notification stand
            $storedJob = $this->findJobWithoutCache($agentBackgroundJobId);
            return $storedJob !== null && !$storedJob->isReported() ? $storedJob : null;
        }
        // the statement is conditional on RUNNING: this stop made the transition, so it cancels the work
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_CANCELLED;
        $agentBackgroundJob->endedAt = $stoppedAt;
        $agentBackgroundJob->reportedAt = $stoppedAt;
        $agentBackgroundJob->reportKind = AgentBackgroundJob::REPORT_KIND_AGENT_STOP;
        $agentBackgroundJob->nextCheckAt = null;
        $agentBackgroundJob->clearLiveStatusWhenEnded();
        $this->aiTrace('backgroundJob.cancelled', ['agentBackgroundJobId' => $agentBackgroundJob->id ?? null, 'reportKind' => AgentBackgroundJob::REPORT_KIND_AGENT_STOP]);
        $agentBackgroundJobProvider = $this->providersService()->findProviderOfKind((string)$agentBackgroundJob->kind);
        if ($agentBackgroundJobProvider !== null) {
            $this->cancelWorkOfJob($agentBackgroundJobProvider, $agentBackgroundJob);
        }
        $this->publishRunningStatusOfRoot((int)$rootConversation->id);
        return $agentBackgroundJob;
    }

    /**
     * The owner's stop of one job: one statement conditional on `state = 'RUNNING' AND reportedAt IS NULL` (CANCELLED,
     * `endedAt`, `delivery = WITHOUT_RESUME`, `nextCheckAt = NULL`), then the provider's cancel, then the notification
     * with {@see AgentBackgroundJob::REPORT_KIND_OWNER_STOP} (it does not wake).
     *
     * @return bool false: the job had ended or was reported already
     * @throws Throwable
     */
    public function stopJobByOwner(AIConversation $rootConversation, AgentBackgroundJob $agentBackgroundJob): bool
    {
        if (!isset($rootConversation->id) || !isset($agentBackgroundJob->id) || (int)$agentBackgroundJob->rootConversationId !== (int)$rootConversation->id) {
            return false;
        }
        $stoppedAt = $this->createNow();
        if (!$this->updateStopByOwner($agentBackgroundJob, (int)$rootConversation->id, $stoppedAt)) {
            return false;
        }
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_CANCELLED;
        $agentBackgroundJob->endedAt = $stoppedAt;
        $agentBackgroundJob->delivery = AgentBackgroundJob::DELIVERY_WITHOUT_RESUME;
        $agentBackgroundJob->nextCheckAt = null;
        $agentBackgroundJob->clearLiveStatusWhenEnded();
        // the provider's cancel reads the stop as it will be stamped (the report below stamps it)
        $agentBackgroundJob->reportKind = AgentBackgroundJob::REPORT_KIND_OWNER_STOP;
        $this->aiTrace('backgroundJob.cancelled', ['agentBackgroundJobId' => $agentBackgroundJob->id, 'reportKind' => AgentBackgroundJob::REPORT_KIND_OWNER_STOP]);
        $agentBackgroundJobProvider = $this->providersService()->findProviderOfKind((string)$agentBackgroundJob->kind);
        if ($agentBackgroundJobProvider !== null) {
            $this->cancelWorkOfJob($agentBackgroundJobProvider, $agentBackgroundJob);
        }
        $this->notificationsService()->notifyRootOfJobEnd($agentBackgroundJob, AgentBackgroundJob::REPORT_KIND_OWNER_STOP);
        $this->bookScheduledRunStoppedWithItsLastWakingWork((int)$rootConversation->id);
        return true;
    }

    /**
     * After the owner's stop of a job (it wakes nothing): a scheduled run that rests between its turns and has no
     * waking work left gets no further turn, so the turn-end booking it deferred for that work never comes — the run
     * is booked as stopped by the owner here (a one-time schedule closes DONE). Best-effort, never breaks the stop.
     */
    protected function bookScheduledRunStoppedWithItsLastWakingWork(int $rootConversationId): void
    {
        try {
            $storedRootConversation = $this->findStoredRootConversationForBooking($rootConversationId);
            if ($storedRootConversation === null || ($storedRootConversation->scheduleId ?? null) === null
                || ($storedRootConversation->runToken ?? null) !== null || $storedRootConversation->getRunState()->isNonTerminal()
                || $this->wakingWorkService()->hasUnfinishedWorkThatWakesWithoutThrowing($storedRootConversation)
            ) {
                return;
            }
            $this->schedulesService()->recordRunStoppedByOwnerOfConversation($storedRootConversation);
        } catch (Throwable $bookingFailure) {
            $this->logFailure($bookingFailure, 'the run of a schedule was not booked after the owner stopped its last job', null, ['rootConversationId' => $rootConversationId]);
        }
    }

    /** The stored root read past the registry (rights lifted); null when it is gone. */
    protected function findStoredRootConversationForBooking(int $rootConversationId): ?AIConversation
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $storedRootConversation = $aIConversationsService->find($rootConversationId, useEntityRegistrCache: false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $storedRootConversation instanceof AIConversation ? $storedRootConversation : null;
    }

    protected function wakingWorkService(): AgentWakingWorkService
    {
        /** @var AgentWakingWorkService $agentWakingWorkService */
        $agentWakingWorkService = DDDService::instance()->getService(AgentWakingWorkService::class);
        return $agentWakingWorkService;
    }

    protected function schedulesService(): AIConversationSchedulesService
    {
        /** @var AIConversationSchedulesService $aIConversationSchedulesService */
        $aIConversationSchedulesService = DDDService::instance()->getService(AIConversationSchedulesService::class);
        return $aIConversationSchedulesService;
    }

    /**
     * Inside the transaction of a turn stop, a run cancel or a deletion: reads the root's unreported jobs `FOR UPDATE`,
     * then one statement stamps them reported (`reportKind`), RUNNING ones CANCELLED, `endedAt` kept or set,
     * `nextCheckAt = NULL`. The caller cancels the work after its commit ({@see cancelWorkOfJobsAfterCommit()}). A
     * delegation child owns no jobs (they belong to its root): nothing is stamped for it.
     *
     * @param AIConversation $conversation The root that is stopped, cancelled or deleted
     * @param DateTime $at The moment of the stop
     * @param string $reportKind {@see AgentBackgroundJob::REPORT_KIND_TURN_STOP}, `…_RUN_CANCEL` or `…_CONVERSATION_DELETED`
     * @return AgentBackgroundJobs The jobs that were RUNNING (only their work is cancelled)
     * @throws Throwable
     */
    public function stampJobsOfStoppedConversationEndedAndReported(AIConversation $conversation, DateTime $at, string $reportKind): AgentBackgroundJobs
    {
        $runningJobs = AgentBackgroundJobs::newInstance();
        if (!isset($conversation->id)) {
            return $runningJobs;
        }
        $runningJobIds = $this->stampUnreportedJobsOfRootConversationId((int)$conversation->id, $at, $reportKind);
        if ($runningJobIds === []) {
            return $runningJobs;
        }
        $runningJobs = $this->findJobsByIds($runningJobIds);
        $this->aiTrace('backgroundJob.cancelled', ['rootConversationId' => $conversation->id, 'reportKind' => $reportKind, 'agentBackgroundJobIds' => $runningJobIds]);
        return $runningJobs;
    }

    /**
     * After the commit of a stop: the provider's cancel for each job; a provider's failure is logged and the others go
     * on (the stop itself is written).
     */
    public function cancelWorkOfJobsAfterCommit(AgentBackgroundJobs $agentBackgroundJobs): void
    {
        foreach ($agentBackgroundJobs->getElements() as $agentBackgroundJob) {
            try {
                $agentBackgroundJobProvider = $this->providersService()->findProviderOfKind((string)$agentBackgroundJob->kind);
            } catch (Throwable $providerLookupFailure) {
                $this->logFailure($providerLookupFailure, 'the provider of a stopped background job could not be found', $agentBackgroundJob);
                continue;
            }
            if ($agentBackgroundJobProvider !== null) {
                $this->cancelWorkOfJob($agentBackgroundJobProvider, $agentBackgroundJob);
            }
        }
    }

    /**
     * The root's jobs with `reportedAt IS NULL` (every delivery), oldest first.
     *
     * @throws Throwable
     */
    public function findUnreportedJobsOfRootConversation(AIConversation $rootConversation): AgentBackgroundJobs
    {
        if (!isset($rootConversation->id)) {
            return AgentBackgroundJobs::newInstance();
        }
        $queryBuilder = $this->createJobsQueryBuilder();
        $alias = DBAgentBackgroundJobs::getBaseModelAlias();
        $queryBuilder->andWhere("{$alias}.rootConversationId = :rootConversationId")
            ->andWhere("{$alias}.reportedAt IS NULL")
            ->setParameter('rootConversationId', (int)$rootConversation->id)
            ->orderBy("{$alias}.id", 'ASC');
        return $this->findJobsByQueryBuilder($queryBuilder);
    }

    /**
     * The root's jobs, newest first.
     *
     * @param int $limit At most this many (the status report reads 20)
     * @throws Throwable
     */
    public function findJobsOfRootConversation(AIConversation $rootConversation, int $limit = 20): AgentBackgroundJobs
    {
        if (!isset($rootConversation->id) || $limit < 1) {
            return AgentBackgroundJobs::newInstance();
        }
        $queryBuilder = $this->createJobsQueryBuilder();
        $alias = DBAgentBackgroundJobs::getBaseModelAlias();
        $queryBuilder->andWhere("{$alias}.rootConversationId = :rootConversationId")
            ->setParameter('rootConversationId', (int)$rootConversation->id)
            ->orderBy("{$alias}.id", 'DESC')
            ->setMaxResults($limit);
        return $this->findJobsByQueryBuilder($queryBuilder);
    }

    /**
     * The jobs the tool-call rows `$toolCallMessageIds` started (`toolCallMessageId IN (…)`, one query, oldest first),
     * read under the CALLER's read rights (the trace of a window: a reader sees the jobs of conversations it may read).
     * Empty without ids.
     *
     * @param int[] $toolCallMessageIds
     * @throws Throwable
     */
    public function findJobsOfToolCallMessageIds(array $toolCallMessageIds): AgentBackgroundJobs
    {
        $toolCallMessageIds = array_values(array_unique(array_filter(array_map('intval', $toolCallMessageIds))));
        if ($toolCallMessageIds === []) {
            return AgentBackgroundJobs::newInstance();
        }
        $queryBuilder = $this->createJobsQueryBuilder();
        $alias = DBAgentBackgroundJobs::getBaseModelAlias();
        $queryBuilder->andWhere("{$alias}.toolCallMessageId IN (:toolCallMessageIds)")
            ->setParameter('toolCallMessageIds', $toolCallMessageIds)
            ->orderBy("{$alias}.id", 'ASC');
        $agentBackgroundJobs = $this->getEntitySetRepoClassInstance()->find($queryBuilder, false);
        return $agentBackgroundJobs instanceof AgentBackgroundJobs ? $agentBackgroundJobs : AgentBackgroundJobs::newInstance();
    }

    /**
     * The unreported job a provider started under `$kind` and `$reference`; null when there is none.
     *
     * @throws Throwable
     */
    public function findUnreportedJobOfReference(string $kind, string $reference): ?AgentBackgroundJob
    {
        $queryBuilder = $this->createJobsQueryBuilder();
        $alias = DBAgentBackgroundJobs::getBaseModelAlias();
        $queryBuilder->andWhere("{$alias}.kind = :kind")
            ->andWhere("{$alias}.reference = :reference")
            ->andWhere("{$alias}.reportedAt IS NULL")
            ->setParameter('kind', $kind)
            ->setParameter('reference', $reference)
            ->orderBy("{$alias}.id", 'DESC')
            ->setMaxResults(1);
        return $this->findJobsByQueryBuilder($queryBuilder)->first();
    }

    /**
     * Whether any job was ever started under `$kind` and `$reference` — every delivery, running, ended or reported (one
     * read of the index `kind, reference`).
     *
     * @throws Throwable
     */
    public function hasJobOfReference(string $kind, string $reference): bool
    {
        return $this->getConnection()->fetchOne(
            'SELECT `id` FROM `' . $this->getTableName() . '` WHERE `kind` = :kind AND `reference` = :reference LIMIT 1',
            ['kind' => $kind, 'reference' => $reference]
        ) !== false;
    }

    /**
     * The ended, unreported jobs of a root whose report is due at its turn head: those with an outcome at once, those
     * without one once they ended before `$endedWithoutOutcomeBefore`. Oldest first.
     *
     * @throws Throwable
     */
    public function findEndedUnreportedJobsOfRootConversation(AIConversation $rootConversation, DateTime $endedWithoutOutcomeBefore): AgentBackgroundJobs
    {
        if (!isset($rootConversation->id)) {
            return AgentBackgroundJobs::newInstance();
        }
        $queryBuilder = $this->createJobsQueryBuilder();
        $alias = DBAgentBackgroundJobs::getBaseModelAlias();
        $queryBuilder->andWhere("{$alias}.rootConversationId = :rootConversationId")
            ->andWhere("{$alias}.reportedAt IS NULL")
            ->andWhere("{$alias}.endedAt IS NOT NULL")
            ->andWhere("({$alias}.outcome IS NOT NULL OR {$alias}.endedAt < :endedWithoutOutcomeBefore)")
            ->setParameter('rootConversationId', (int)$rootConversation->id)
            ->setParameter('endedWithoutOutcomeBefore', $this->formatMoment($endedWithoutOutcomeBefore))
            ->orderBy("{$alias}.id", 'ASC');
        return $this->findJobsByQueryBuilder($queryBuilder);
    }

    /**
     * Reaper: jobs that ended before `$endedBefore` and are still unreported, oldest end first.
     *
     * @throws Throwable
     */
    public function findUnreportedJobsEndedBefore(DateTime $endedBefore, int $limit = self::REAPER_PASS_ROW_LIMIT): AgentBackgroundJobs
    {
        $queryBuilder = $this->createJobsQueryBuilder();
        $alias = DBAgentBackgroundJobs::getBaseModelAlias();
        $queryBuilder->andWhere("{$alias}.reportedAt IS NULL")
            ->andWhere("{$alias}.endedAt < :endedBefore")
            ->setParameter('endedBefore', $this->formatMoment($endedBefore))
            ->orderBy("{$alias}.endedAt", 'ASC')
            ->setMaxResults($limit);
        return $this->findJobsByQueryBuilder($queryBuilder);
    }

    /**
     * One job read from its row (no registry cache, rights lifted); null when it is gone.
     *
     * @throws Throwable
     */
    public function findJobWithoutCache(int $agentBackgroundJobId): ?AgentBackgroundJob
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentBackgroundJob = $this->find($agentBackgroundJobId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentBackgroundJob instanceof AgentBackgroundJob ? $agentBackgroundJob : null;
    }

    /**
     * Whether the root has any job at all (one indexed read; {@see AIConversation::hasBackgroundJobHistory()} keeps it).
     *
     * @throws Throwable
     */
    public function hasJobOfRootConversation(AIConversation $rootConversation): bool
    {
        if (!isset($rootConversation->id)) {
            return false;
        }
        return $this->getConnection()->fetchOne(
            'SELECT `id` FROM `' . $this->getTableName() . '` WHERE `rootConversationId` = :rootConversationId LIMIT 1',
            ['rootConversationId' => (int)$rootConversation->id]
        ) !== false;
    }

    /**
     * Whether the root has an unreported job whose end wakes it (`delivery = RESUME`): the job half of the shared
     * question ({@see AgentWakingWorkService}), one read of the index `rootConversationId, reportedAt`.
     *
     * @throws Throwable
     */
    public function hasUnreportedResumingJobOfRootConversation(AIConversation $rootConversation): bool
    {
        if (!isset($rootConversation->id)) {
            return false;
        }
        return $this->getConnection()->fetchOne(
            'SELECT `id` FROM `' . $this->getTableName() . '` WHERE `rootConversationId` = :rootConversationId'
            . ' AND `reportedAt` IS NULL AND `delivery` = :resume LIMIT 1',
            ['rootConversationId' => (int)$rootConversation->id, 'resume' => AgentBackgroundJob::DELIVERY_RESUME]
        ) !== false;
    }

    /**
     * {@see hasUnreportedResumingJobOfRootConversation()} for the checked stop, which waits for such a job: a job still
     * RUNNING past its deadline plus the reaper's grace (`overdueCheckGraceSeconds`) does not count — the reaper would
     * have ended it, so a stalled reaper or worker holds the check back no longer than that
     * ({@see AgentBackgroundJob::isRunningPastItsDeadline()}).
     *
     * @throws Throwable
     */
    public function hasUnreportedResumingJobWithinItsDeadlineOfRootConversation(AIConversation $rootConversation): bool
    {
        if (!isset($rootConversation->id)) {
            return false;
        }
        return $this->getConnection()->fetchOne(
            'SELECT `id` FROM `' . $this->getTableName() . '` WHERE `rootConversationId` = :rootConversationId'
            . ' AND `reportedAt` IS NULL AND `delivery` = :resume'
            . ' AND (`state` <> :running OR `deadlineAt` >= :stalledBefore) LIMIT 1',
            [
                'rootConversationId' => (int)$rootConversation->id,
                'resume' => AgentBackgroundJob::DELIVERY_RESUME,
                'running' => AgentBackgroundJob::STATE_RUNNING,
                'stalledBefore' => $this->formatMoment($this->createMomentAfter($this->createNow(), -$this->getOverdueCheckGraceSeconds())),
            ]
        ) !== false;
    }

    /**
     * The state note of the model input (tail entry `BACKGROUND_WORK`): `Running in the background: «…» (95 s), …`, each
     * job by its label without its number ({@see AgentBackgroundJob::buildStillRunningName()}); null without an
     * unreported job. A conversation without a job history reads nothing beyond its memo
     * ({@see AIConversation::hasBackgroundJobHistory()}).
     *
     * @throws Throwable
     */
    public function buildRunningJobsNote(AIConversation $rootConversation, DateTime $now): ?string
    {
        if (!$rootConversation->hasBackgroundJobHistory()) {
            return null;
        }
        return static::buildRunningJobsNoteText($this->findUnreportedJobsOfRootConversation($rootConversation), $now);
    }

    /** The wording of {@see buildRunningJobsNote()} over the unreported jobs; null for none. */
    public static function buildRunningJobsNoteText(AgentBackgroundJobs $unreportedBackgroundJobs, DateTime $now): ?string
    {
        $runningNames = [];
        foreach ($unreportedBackgroundJobs->getElements() as $unreportedBackgroundJob) {
            $runningNames[] = $unreportedBackgroundJob->buildStillRunningName($now);
        }
        if ($runningNames === []) {
            return null;
        }
        return 'Running in the background: ' . implode(', ', $runningNames) . '. Their results are NOT available yet; '
            . 'each end arrives as a notification. Never report one as finished before its notification.';
    }

    /** `AI.backgroundJobs.detachWindowSeconds` */
    public function getDetachWindowSeconds(): int
    {
        return $this->readIntSetting('detachWindowSeconds', self::DEFAULT_DETACH_WINDOW_SECONDS);
    }

    /**
     * The detach window THIS call may still wait: the window of its step (`AI.backgroundJobs.detachWindowSeconds`) less
     * what the calls of the same step ran before it. Separate windows per call add up: `readDocuments` 30 s, then
     * `shell` another 30 s, and the turn answered after more than a minute. The
     * step is read off its rows — the calls one model step emitted share {@see ToolCall::$emittedBatchId} and carry
     * {@see ToolCall::$durationSeconds} once they ran — so no state lives between calls. A later call keeps
     * {@see MIN_DETACH_WINDOW_SECONDS_OF_A_LATER_CALL}. A call without a step (no rows, a single call, a direct call)
     * gets the whole window.
     */
    public function findDetachWindowSecondsOfCall(?AgentToolCallProvenance $agentToolCallProvenance): int
    {
        $windowSeconds = max(1, $this->getDetachWindowSeconds());
        if ($agentToolCallProvenance === null) {
            return $windowSeconds;
        }
        $callToolCall = $agentToolCallProvenance->toolCallOriginMessage?->toolCall ?? null;
        return static::computeDetachWindowSecondsOfStep(
            $windowSeconds,
            $agentToolCallProvenance->conversationMessages,
            $callToolCall instanceof ToolCall ? $callToolCall : null,
            $agentToolCallProvenance->toolCallId
        );
    }

    /**
     * {@see findDetachWindowSecondsOfCall()} over the rows: `$windowSeconds` less the run time of the calls of the same
     * emission batch as `$callToolCall` that ran already, at least {@see MIN_DETACH_WINDOW_SECONDS_OF_A_LATER_CALL}.
     */
    public static function computeDetachWindowSecondsOfStep(int $windowSeconds, ?AIConversationMessages $conversationMessages, ?ToolCall $callToolCall, ?string $toolCallId): int
    {
        $emittedBatchId = $callToolCall?->emittedBatchId ?? null;
        if ($conversationMessages === null || $emittedBatchId === null || $emittedBatchId === '') {
            return $windowSeconds;
        }
        $spentSeconds = 0.0;
        foreach ($conversationMessages->getElements() as $conversationMessage) {
            if (($conversationMessage->messageType ?? null) !== AIConversationMessage::MESSAGE_TOOL_CALL) {
                continue;
            }
            $siblingToolCall = $conversationMessage->toolCall ?? null;
            if (!$siblingToolCall instanceof ToolCall || $siblingToolCall === $callToolCall || ($siblingToolCall->emittedBatchId ?? null) !== $emittedBatchId) {
                continue;
            }
            if ($toolCallId !== null && ($siblingToolCall->toolCallId ?? null) === $toolCallId) {
                continue;
            }
            $spentSeconds += max(0.0, (float)($siblingToolCall->durationSeconds ?? 0.0));
        }
        if ($spentSeconds <= 0.0) {
            return $windowSeconds;
        }
        return max(min(self::MIN_DETACH_WINDOW_SECONDS_OF_A_LATER_CALL, $windowSeconds), (int)floor($windowSeconds - $spentSeconds));
    }

    /** `AI.backgroundJobs.maxRunSeconds`: the cap of every deadline and every wake-up */
    public function getMaxRunSeconds(): int
    {
        return $this->readIntSetting('maxRunSeconds', self::DEFAULT_MAX_RUN_SECONDS);
    }

    /** `AI.backgroundJobs.maxUnreportedJobsPerConversation` */
    public function getMaxUnreportedJobsPerConversation(): int
    {
        return $this->readIntSetting('maxUnreportedJobsPerConversation', self::DEFAULT_MAX_UNREPORTED_JOBS_PER_CONVERSATION);
    }

    /** `AI.backgroundJobs.timer.maxOpenPerConversation` */
    public function getTimerMaxOpenPerConversation(): int
    {
        return $this->readIntSetting('timer.maxOpenPerConversation', self::DEFAULT_TIMER_MAX_OPEN_PER_CONVERSATION);
    }

    /** `AI.backgroundJobs.timer.maxWakeUpsWithoutOwnerMessage` */
    public function getTimerMaxWakeUpsWithoutOwnerMessage(): int
    {
        return $this->readIntSetting('timer.maxWakeUpsWithoutOwnerMessage', self::DEFAULT_TIMER_MAX_WAKE_UPS_WITHOUT_OWNER_MESSAGE);
    }

    /** `AI.backgroundJobs.scheduledRun.maxJobsPerRun`: the jobs one scheduled run starts at most (every kind, reported ones included) */
    public function getScheduledRunMaxJobsPerRun(): int
    {
        return $this->readIntSetting('scheduledRun.maxJobsPerRun', self::DEFAULT_SCHEDULED_RUN_MAX_JOBS_PER_RUN);
    }

    /** `AI.backgroundJobs.maxJobsPerOwnerTurn` */
    public function getMaxJobsPerOwnerTurn(): int
    {
        return $this->readIntSetting('maxJobsPerOwnerTurn', self::DEFAULT_MAX_JOBS_PER_OWNER_TURN);
    }

    /** `AI.backgroundJobs.outcomeCollectGraceSeconds` */
    public function getOutcomeCollectGraceSeconds(): int
    {
        return $this->readIntSetting('outcomeCollectGraceSeconds', self::DEFAULT_OUTCOME_COLLECT_GRACE_SECONDS);
    }

    /** `AI.backgroundJobs.overdueCheckGraceSeconds` */
    public function getOverdueCheckGraceSeconds(): int
    {
        return $this->readIntSetting('overdueCheckGraceSeconds', self::DEFAULT_OVERDUE_CHECK_GRACE_SECONDS);
    }

    /** The current moment with second precision (every stored and compared moment of a job has it). */
    public function createNow(): DateTime
    {
        return DateTime::fromTimestamp(time());
    }

    /** `Y-m-d H:i:s` of a moment. */
    public function formatMoment(DateTime $moment): string
    {
        return $moment->format(self::MOMENT_FORMAT);
    }

    /**
     * The insert of {@see startJob()} and {@see startJobOfConversation()}: inside the claim-fenced write of
     * `$fencedConversation` (the index lock, the row locked and its claim compared with `$runToken`) the root row is
     * read (gone or deleted: refused), the root's unreported jobs counted (the limit: refused), the row inserted.
     *
     * @throws AgentBackgroundJobRefusedException
     * @throws AgentRunClaimLostException
     * @throws Throwable
     */
    protected function insertJobInFencedWrite(
        AIConversation $fencedConversation,
        ?string $runToken,
        AgentBackgroundJob $agentBackgroundJob,
        AgentBackgroundJobStart $agentBackgroundJobStart,
        bool $observedByCheckMessages
    ): void {
        $messagesService = $this->messagesService();
        $writeScope = $messagesService->openClaimFencedWrite($fencedConversation, $runToken);
        try {
            $rootRow = $this->readRootConversationRow((int)$agentBackgroundJob->rootConversationId);
            if ($rootRow === null || ($rootRow['deletedAt'] ?? null) !== null) {
                throw new AgentBackgroundJobRefusedException($this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION));
            }
            if ($this->countUnreportedJobsOfRootConversationId((int)$agentBackgroundJob->rootConversationId) >= $this->getMaxUnreportedJobsPerConversation()) {
                throw new AgentBackgroundJobRefusedException($this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_TOO_MANY_JOBS));
            }
            if (($agentBackgroundJob->accountId ?? null) === null && isset($rootRow['accountId'])) {
                $agentBackgroundJob->accountId = (int)$rootRow['accountId'];
            }
            if (($agentBackgroundJob->agentSpaceId ?? null) === null && isset($rootRow['agentSpaceId'])) {
                $agentBackgroundJob->agentSpaceId = (int)$rootRow['agentSpaceId'];
            }
            $this->fillStartFields($agentBackgroundJob, $agentBackgroundJobStart, $observedByCheckMessages);
            $this->insertJobRow($agentBackgroundJob);
        } catch (Throwable $insertFailure) {
            $messagesService->rollBackClaimFencedWrite($writeScope, $insertFailure);
        }
        $messagesService->commitClaimFencedWrite($writeScope);
    }

    /**
     * The fields of a new row the start names: kind, reference, label, delivery, moments, the first check. The deadline
     * is cut to the longest run, but never before `dueAt + DEADLINE_GRACE_AFTER_DUE_SECONDS`.
     */
    protected function fillStartFields(AgentBackgroundJob $agentBackgroundJob, AgentBackgroundJobStart $agentBackgroundJobStart, bool $observedByCheckMessages): void
    {
        $startedAt = $this->createNow();
        $latestDeadlineAt = $this->createMomentAfter($startedAt, $this->getMaxRunSeconds());
        if ($agentBackgroundJobStart->dueAt !== null) {
            // a job with a due time (a wake-up) is never cut before its due time and the grace after it
            $latestDeadlineAt = DateTime::fromTimestamp(max(
                $latestDeadlineAt->getTimestamp(),
                $agentBackgroundJobStart->dueAt->getTimestamp() + self::DEADLINE_GRACE_AFTER_DUE_SECONDS
            ));
        }
        $requestedDeadlineAt = $agentBackgroundJobStart->deadlineAt ?? $latestDeadlineAt;
        $agentBackgroundJob->kind = $agentBackgroundJobStart->kind;
        $agentBackgroundJob->reference = $this->cutText($agentBackgroundJobStart->reference, 255);
        $agentBackgroundJob->label = $this->cutText($agentBackgroundJobStart->label, 255);
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_RUNNING;
        $agentBackgroundJob->delivery = $agentBackgroundJobStart->delivery;
        $agentBackgroundJob->liveStatus = null;
        $agentBackgroundJob->liveNote = null;
        $agentBackgroundJob->startedAt = $startedAt;
        $agentBackgroundJob->dueAt = $agentBackgroundJobStart->dueAt !== null ? DateTime::fromTimestamp($agentBackgroundJobStart->dueAt->getTimestamp()) : null;
        $deadlineTimestamp = min($requestedDeadlineAt->getTimestamp(), $latestDeadlineAt->getTimestamp());
        if ($agentBackgroundJobStart->dueAt !== null) {
            // a requested deadline before the due time and its grace would end the job before its provider may read it
            $deadlineTimestamp = max($deadlineTimestamp, $agentBackgroundJobStart->dueAt->getTimestamp() + self::DEADLINE_GRACE_AFTER_DUE_SECONDS);
        }
        $agentBackgroundJob->deadlineAt = DateTime::fromTimestamp($deadlineTimestamp);
        $agentBackgroundJob->nextCheckAt = $observedByCheckMessages
            ? $this->createMomentAfter($startedAt, AgentBackgroundJobCheckMessage::CHECK_DELAYS_SECONDS[0])
            : null;
        $agentBackgroundJob->lastCheckedAt = null;
        $agentBackgroundJob->checkCount = 0;
        $agentBackgroundJob->endedAt = null;
        $agentBackgroundJob->reportedAt = null;
        $agentBackgroundJob->reportKind = null;
        $agentBackgroundJob->outcome = null;
    }

    /**
     * After the commit of a start: the trace line, the first check message, the realtime tick. A failed tick is logged
     * (the job is written; the chat's activity read shows it all the same).
     */
    protected function afterJobStarted(AgentBackgroundJob $agentBackgroundJob, bool $observedByCheckMessages): void
    {
        $this->aiTrace('backgroundJob.started', [
            'agentBackgroundJobId' => $agentBackgroundJob->id ?? null,
            'rootConversationId' => $agentBackgroundJob->rootConversationId,
            'startedByConversationId' => $agentBackgroundJob->startedByConversationId,
            'kind' => $agentBackgroundJob->kind,
            'delivery' => $agentBackgroundJob->delivery,
            'observedByCheckMessages' => $observedByCheckMessages,
        ]);
        if ($observedByCheckMessages && $agentBackgroundJob->nextCheckAt !== null) {
            $this->dispatchCheckMessage($agentBackgroundJob, $agentBackgroundJob->nextCheckAt, AgentBackgroundJobCheckMessage::CHECK_DELAYS_SECONDS[0]);
        }
        $this->publishRunningStatusOfRoot((int)$agentBackgroundJob->rootConversationId);
    }

    /** A refusal with its text. */
    protected function refuse(string $refusalReason, ?string $kind = null): AgentBackgroundJobAdmission
    {
        return AgentBackgroundJobAdmission::refused($refusalReason, $this->buildRefusalText($refusalReason, $kind));
    }

    /**
     * The outcome the provider collects; a missing provider or a provider that throws gives an outcome that says so
     * (the failure is logged).
     */
    protected function collectOutcomeFromProvider(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobOutcome
    {
        try {
            $agentBackgroundJobProvider = $this->providersService()->findProviderOfKind((string)$agentBackgroundJob->kind);
            if ($agentBackgroundJobProvider === null) {
                return AgentBackgroundJobOutcome::create('The result is not available: no installed module knows background jobs of the kind "' . $agentBackgroundJob->kind . '".');
            }
            return $agentBackgroundJobProvider->collectOutcome($agentBackgroundJob);
        } catch (Throwable $collectFailure) {
            $this->logFailure($collectFailure, 'the outcome of a background job could not be collected', $agentBackgroundJob);
            return AgentBackgroundJobOutcome::create('The result could not be collected: ' . $collectFailure->getMessage());
        }
    }

    /** The provider's cancel; a failure is logged (the stop or the end is written all the same). */
    protected function cancelWorkOfJob(AgentBackgroundJobProviderInterface $agentBackgroundJobProvider, AgentBackgroundJob $agentBackgroundJob): void
    {
        try {
            $agentBackgroundJobProvider->cancel($agentBackgroundJob);
        } catch (Throwable $cancelFailure) {
            $this->logFailure($cancelFailure, 'the work of a background job could not be cancelled', $agentBackgroundJob);
        }
    }

    /** @throws InternalErrorException The state is no end state */
    protected function assertIsEndState(string $endState, AgentBackgroundJob $agentBackgroundJob): void
    {
        if (!in_array($endState, AgentBackgroundJob::ENDED_STATES, true)) {
            throw new InternalErrorException(sprintf(
                'Background job %s (kind "%s") cannot end in the state "%s": it is none of %s.',
                $agentBackgroundJob->id ?? '?',
                $agentBackgroundJob->kind ?? '?',
                $endState,
                implode(', ', AgentBackgroundJob::ENDED_STATES)
            ));
        }
    }

    /** Whether a provider of `$kind` exists and is observed by reading (then check messages run). */
    protected function isKindObservedByReading(string $kind): bool
    {
        return $this->providersService()->findProviderOfKind($kind)?->isObservedByReading() ?? false;
    }

    /** The run token this process holds for the conversation of `$conversationId` (null: a synchronous drive). */
    protected function findRunTokenOfConversationId(int $conversationId): ?string
    {
        return $this->runClaimsService()->getRunTokenClaimedInThisProcess($this->buildBareConversation($conversationId));
    }

    /** A bare conversation for the fenced writes and the claim registry: its id and an empty loaded message set. */
    protected function buildBareConversation(int $conversationId): AIConversation
    {
        $bareConversation = AIConversation::newInstance();
        $bareConversation->id = $conversationId;
        $bareConversation->messages = AIConversationMessages::newInstance();
        return $bareConversation;
    }

    /**
     * Acts as the account of the job (its conversation's owner): the check, the provider's work and the messages it
     * dispatches run under it. A job without a resolvable account keeps the current one.
     */
    protected function actAsAccountOfJob(AgentBackgroundJob $agentBackgroundJob): void
    {
        $accountId = $agentBackgroundJob->accountId ?? null;
        if ($accountId === null || (int)(AuthService::instance()->getAccount()?->id ?? 0) === (int)$accountId) {
            return;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $account = Account::getService()->find((int)$accountId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if ($account instanceof Account) {
            AuthService::instance()->setAccount($account);
        }
    }

    /**
     * The realtime tick of the root with run status RUNNING (a start, a stop by the agent). The stored root, so the
     * tick names the newest message; a failure is logged.
     */
    protected function publishRunningStatusOfRoot(int $rootConversationId): void
    {
        try {
            DDDService::instance()->deactivateEntityRightsRestrictions();
            try {
                $storedRootConversation = $this->conversationsService()->find($rootConversationId, false);
            } finally {
                DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
            }
            if (!$storedRootConversation instanceof AIConversation) {
                return;
            }
            $this->realtimeSignalService()->publishChangeSignal($storedRootConversation, AIConversationRealtimeSignalService::STATUS_RUNNING);
        } catch (Throwable $publishFailure) {
            $this->logFailure($publishFailure, 'the realtime signal of a background job was not published', null, ['rootConversationId' => $rootConversationId]);
        }
    }

    /** Dispatches the check of the job for `$nextCheckAt`, delayed by `$delaySeconds` (one of the steps, or 0). */
    protected function dispatchCheckMessage(AgentBackgroundJob $agentBackgroundJob, DateTime $nextCheckAt, int $delaySeconds): void
    {
        $agentBackgroundJobCheckMessage = new AgentBackgroundJobCheckMessage((int)$agentBackgroundJob->id, $this->formatMoment($nextCheckAt), isset($agentBackgroundJob->rootConversationId) ? (int)$agentBackgroundJob->rootConversationId : null);
        $agentBackgroundJobCheckMessage->dispatch($delaySeconds > 0 ? [new DelayStamp($delaySeconds * 1000)] : []);
    }

    /**
     * Logs a failure that must not stop the caller (a provider, a realtime tick, one row of a reaper pass) to the
     * issues log of the application.
     *
     * @param array<string, mixed> $additionalContext
     */
    protected function logFailure(Throwable $failure, string $what, ?AgentBackgroundJob $agentBackgroundJob, array $additionalContext = []): void
    {
        $context = $additionalContext + [
            'agentBackgroundJobId' => $agentBackgroundJob?->id ?? null,
            'kind' => $agentBackgroundJob?->kind ?? null,
            'rootConversationId' => $agentBackgroundJob?->rootConversationId ?? null,
        ];
        /** @var IssuesLogService $issuesLogService */
        $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
        $loggedFailure = new RuntimeException('Background jobs: ' . $what . ' — ' . $failure->getMessage(), 0, $failure);
        $rootConversationId = $agentBackgroundJob?->rootConversationId ?? null;
        // a private conversation's failure is logged with its class and place only (the issues log's private scope);
        // an unreadable setting counts as private
        try {
            $isOfPrivateConversation = $rootConversationId !== null && $this->contentCodecService()->isConversationContentPrivate((int)$rootConversationId);
        } catch (Throwable) {
            $isOfPrivateConversation = true;
        }
        $privateContentScopeOpenBefore = $isOfPrivateConversation ? $issuesLogService->enterPrivateContentScope() : null;
        try {
            $issuesLogService->logThrowable($loggedFailure, LogLevel::WARNING, $context, false, IssuesLogService::LOG_MESSAGE_SECTION_MESSENGER);
        } finally {
            if ($privateContentScopeOpenBefore !== null) {
                $issuesLogService->restorePrivateContentScope($privateContentScopeOpenBefore);
            }
        }
        $this->aiTrace('backgroundJob.failure', $context + ['what' => $what, 'error' => $failure->getMessage()]);
    }

    /** `$moment` plus `$seconds` (negative: before), second precision. */
    protected function createMomentAfter(DateTime $moment, int $seconds): DateTime
    {
        return DateTime::fromTimestamp($moment->getTimestamp() + $seconds);
    }

    /** `$text` cut to `$maxLength` characters (null stays null). */
    protected function cutText(?string $text, int $maxLength): ?string
    {
        if ($text === null) {
            return null;
        }
        return mb_strlen($text) <= $maxLength ? $text : mb_substr($text, 0, $maxLength - 1) . '…';
    }

    /** An int setting below `AI.backgroundJobs` (`timer.maxOpenPerConversation` walks into the nested array). */
    protected function readIntSetting(string $key, int $default): int
    {
        $value = Config::get(self::CONFIG_PATH);
        foreach (explode('.', $key) as $keySegment) {
            if (!is_array($value) || !array_key_exists($keySegment, $value)) {
                return $default;
            }
            $value = $value[$keySegment];
        }
        return is_numeric($value) ? (int)$value : $default;
    }

    // ---- the statements (a test double replaces them with memory) ----

    /**
     * Claims the chain of one check: `lastCheckedAt`, `checkCount + 1` where the job is RUNNING and `nextCheckAt` is
     * still the moment the message was sent for.
     *
     * @throws Throwable
     */
    protected function claimCheckChain(AgentBackgroundJob $agentBackgroundJob, string $expectedNextCheckAt, DateTime $now): bool
    {
        $claimed = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `lastCheckedAt` = :now, `checkCount` = `checkCount` + 1, `updated` = :now'
            . ' WHERE `id` = :id AND `state` = :running AND `nextCheckAt` = :expectedNextCheckAt',
            ['now' => $this->formatMoment($now), 'id' => (int)$agentBackgroundJob->id, 'running' => AgentBackgroundJob::STATE_RUNNING, 'expectedNextCheckAt' => $expectedNextCheckAt]
        ) === 1;
        $this->forgetJobInRegistry($agentBackgroundJob);
        return $claimed;
    }

    /**
     * The progress of a job whose work reports itself (a background tool call that copies many files): `liveStatus`
     * RUNNING and `liveNote` = `$progressNote` (cut to {@see LIVE_NOTE_MAX_LENGTH}) where the job still runs, then the
     * realtime tick of its root, so the owner's chat reads the new line (the job's line shows the note) and the agent
     * reads it in `check_delegations`. False when the job had ended. The end clears `liveStatus` and keeps the note.
     *
     * @throws Throwable
     */
    public function recordProgressOfRunningJob(AgentBackgroundJob $agentBackgroundJob, string $progressNote): bool
    {
        $liveNote = $this->cutText(trim($progressNote), self::LIVE_NOTE_MAX_LENGTH);
        $recorded = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `liveStatus` = :liveStatus, `liveNote` = :liveNote, `updated` = :updatedAt'
            . ' WHERE `id` = :id AND `state` = :running',
            [
                'liveStatus' => AgentBackgroundJob::LIVE_STATUS_RUNNING,
                'liveNote' => $this->encodeLiveNoteOfJob($agentBackgroundJob, $liveNote),
                'updatedAt' => $this->formatMoment($this->createNow()),
                'id' => (int)$agentBackgroundJob->id,
                'running' => AgentBackgroundJob::STATE_RUNNING,
            ]
        ) === 1;
        $this->forgetJobInRegistry($agentBackgroundJob);
        if ($recorded) {
            $agentBackgroundJob->liveStatus = AgentBackgroundJob::LIVE_STATUS_RUNNING;
            $agentBackgroundJob->liveNote = $liveNote;
            $this->publishRunningStatusOfRoot((int)$agentBackgroundJob->rootConversationId);
        }
        return $recorded;
    }

    /**
     * The reading and the next check: `liveStatus`, `liveNote`, `nextCheckAt` where the job is RUNNING and its chain is
     * still the one of `$expectedNextCheckAt`.
     *
     * @throws Throwable
     */
    protected function storeReadingAndNextCheck(AgentBackgroundJob $agentBackgroundJob, string $expectedNextCheckAt, string $liveStatus, ?string $liveNote, DateTime $followingCheckAt): bool
    {
        $stored = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `liveStatus` = :liveStatus, `liveNote` = :liveNote, `nextCheckAt` = :followingCheckAt,'
            . ' `updated` = :updatedAt WHERE `id` = :id AND `state` = :running AND `nextCheckAt` = :expectedNextCheckAt',
            [
                'updatedAt' => $this->formatMoment($this->createNow()),
                'liveStatus' => $liveStatus,
                'liveNote' => $this->encodeLiveNoteOfJob($agentBackgroundJob, $liveNote),
                'followingCheckAt' => $this->formatMoment($followingCheckAt),
                'id' => (int)$agentBackgroundJob->id,
                'running' => AgentBackgroundJob::STATE_RUNNING,
                'expectedNextCheckAt' => $expectedNextCheckAt,
            ]
        ) === 1;
        $this->forgetJobInRegistry($agentBackgroundJob);
        return $stored;
    }

    /**
     * `nextCheckAt = $followingCheckAt` where the job is RUNNING and `nextCheckAt` is `$expectedNextCheckAt` (the
     * reaper's redispatch, the reschedule after a failed check).
     *
     * @throws Throwable
     */
    protected function moveNextCheck(AgentBackgroundJob $agentBackgroundJob, string $expectedNextCheckAt, DateTime $followingCheckAt): bool
    {
        if ($this->formatMoment($followingCheckAt) === $expectedNextCheckAt) {
            return false;
        }
        $moved = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `nextCheckAt` = :followingCheckAt, `updated` = :updatedAt'
            . ' WHERE `id` = :id AND `state` = :running AND `nextCheckAt` = :expectedNextCheckAt',
            [
                'updatedAt' => $this->formatMoment($this->createNow()),
                'followingCheckAt' => $this->formatMoment($followingCheckAt),
                'id' => (int)$agentBackgroundJob->id,
                'running' => AgentBackgroundJob::STATE_RUNNING,
                'expectedNextCheckAt' => $expectedNextCheckAt,
            ]
        ) === 1;
        $this->forgetJobInRegistry($agentBackgroundJob);
        return $moved;
    }

    /**
     * The end claim: `state`, `endedAt`, `nextCheckAt = NULL`, `liveStatus = NULL` (the last reading no longer holds),
     * `updated`, the live note of the job (when it carries one) where the job is RUNNING.
     *
     * @throws Throwable
     */
    protected function updateEndOfJob(AgentBackgroundJob $agentBackgroundJob, string $endState, DateTime $endedAt): bool
    {
        $ended = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `state` = :endState, `endedAt` = :endedAt, `nextCheckAt` = NULL,'
            . ' `liveStatus` = NULL, `updated` = :endedAt, `liveNote` = COALESCE(:liveNote, `liveNote`) WHERE `id` = :id AND `state` = :running',
            [
                'endState' => $endState,
                'endedAt' => $this->formatMoment($endedAt),
                'liveNote' => $this->encodeLiveNoteOfJob($agentBackgroundJob, $agentBackgroundJob->liveNote ?? null),
                'id' => (int)$agentBackgroundJob->id,
                'running' => AgentBackgroundJob::STATE_RUNNING,
            ]
        ) === 1;
        $this->forgetJobInRegistry($agentBackgroundJob);
        return $ended;
    }

    /**
     * The outcome column, once: written only where no outcome is stored yet (two collectors of a job that ended without
     * one: the second, whose collection may have failed, never overwrites the first). No other column is written but
     * `updated`.
     *
     * @return bool false: an outcome was stored already
     * @throws Throwable
     */
    protected function storeOutcome(AgentBackgroundJob $agentBackgroundJob): bool
    {
        $agentBackgroundJobOutcome = $agentBackgroundJob->outcome ?? null;
        if (!$agentBackgroundJobOutcome instanceof AgentBackgroundJobOutcome) {
            return false;
        }
        $stored = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `outcome` = :outcome, `updated` = :updatedAt WHERE `id` = :id AND `outcome` IS NULL',
            [
                'updatedAt' => $this->formatMoment($this->createNow()),
                // a private conversation's outcome is stored encoded; a locked one throws (the outcome stays owed)
                'outcome' => $this->contentCodecService()->encodeJsonDocument(
                    (int)$agentBackgroundJob->rootConversationId,
                    json_encode($agentBackgroundJobOutcome->mapToRepository(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    AIConversationContentFields::BACKGROUND_JOB_OUTCOME
                ),
                'id' => (int)$agentBackgroundJob->id,
            ]
        ) === 1;
        $this->forgetJobInRegistry($agentBackgroundJob);
        return $stored;
    }

    /**
     * The report stamp: `reportedAt`, `reportKind` where `reportedAt IS NULL`.
     *
     * @throws Throwable
     */
    protected function updateReportStamp(AgentBackgroundJob $agentBackgroundJob, string $reportKind, DateTime $reportedAt): bool
    {
        $stamped = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `reportedAt` = :reportedAt, `reportKind` = :reportKind, `updated` = :reportedAt'
            . ' WHERE `id` = :id AND `reportedAt` IS NULL',
            ['reportedAt' => $this->formatMoment($reportedAt), 'reportKind' => $reportKind, 'id' => (int)$agentBackgroundJob->id]
        ) === 1;
        $this->forgetJobInRegistry($agentBackgroundJob);
        return $stamped;
    }

    /**
     * The agent's stop: CANCELLED (a job that ended keeps its state), `endedAt` kept or set, reported `AGENT_STOP`,
     * `nextCheckAt = NULL`, `liveStatus = NULL`, `updated` where the root's job is unreported.
     *
     * @throws Throwable
     */
    protected function updateStopByAgent(AgentBackgroundJob $agentBackgroundJob, DateTime $stoppedAt): bool
    {
        $stopped = (int)$this->getConnection()->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `state` = :cancelled,'
            . ' `endedAt` = :stoppedAt, `reportedAt` = :stoppedAt, `reportKind` = :agentStop, `nextCheckAt` = NULL,'
            . ' `liveStatus` = NULL, `updated` = :stoppedAt WHERE `id` = :id AND `rootConversationId` = :rootConversationId AND `state` = :running AND `reportedAt` IS NULL',
            [
                'running' => AgentBackgroundJob::STATE_RUNNING,
                'cancelled' => AgentBackgroundJob::STATE_CANCELLED,
                'stoppedAt' => $this->formatMoment($stoppedAt),
                'agentStop' => AgentBackgroundJob::REPORT_KIND_AGENT_STOP,
                'id' => (int)$agentBackgroundJob->id,
                'rootConversationId' => (int)$agentBackgroundJob->rootConversationId,
            ]
        ) === 1;
        $this->forgetJobInRegistry($agentBackgroundJob);
        return $stopped;
    }

    /**
     * The owner's stop: CANCELLED, `endedAt`, `delivery = WITHOUT_RESUME`, `nextCheckAt = NULL`, `reportKind = OWNER_STOP`,
     * `liveStatus = NULL`, `updated` where the root's job is RUNNING and unreported.
     *
     * @throws Throwable
     */
    protected function updateStopByOwner(AgentBackgroundJob $agentBackgroundJob, int $rootConversationId, DateTime $stoppedAt): bool
    {
        $stopped = (int)$this->getConnection()->executeStatement(
            // `reportKind` names the owner's stop in the same statement (`reportedAt` stays NULL until the notification):
            // a lost notification is recognised as the owner's stop by it, not by the state CANCELLED alone
            'UPDATE `' . $this->getTableName() . '` SET `state` = :cancelled, `endedAt` = :stoppedAt, `delivery` = :withoutResume, `nextCheckAt` = NULL,'
            . ' `liveStatus` = NULL, `updated` = :stoppedAt, `reportKind` = :ownerStop WHERE `id` = :id AND `rootConversationId` = :rootConversationId AND `state` = :running AND `reportedAt` IS NULL',
            [
                'ownerStop' => AgentBackgroundJob::REPORT_KIND_OWNER_STOP,
                'cancelled' => AgentBackgroundJob::STATE_CANCELLED,
                'stoppedAt' => $this->formatMoment($stoppedAt),
                'withoutResume' => AgentBackgroundJob::DELIVERY_WITHOUT_RESUME,
                'id' => (int)$agentBackgroundJob->id,
                'rootConversationId' => $rootConversationId,
                'running' => AgentBackgroundJob::STATE_RUNNING,
            ]
        ) === 1;
        $this->forgetJobInRegistry($agentBackgroundJob);
        return $stopped;
    }

    /**
     * The stamp of a stop, inside the caller's transaction: the root's unreported rows read `FOR UPDATE`, then one
     * statement stamps them all (every row is ended afterwards: `liveStatus = NULL`, `updated`). Returns the ids of the
     * rows that were RUNNING.
     *
     * @return int[]
     * @throws Throwable
     */
    protected function stampUnreportedJobsOfRootConversationId(int $rootConversationId, DateTime $at, string $reportKind): array
    {
        $connection = $this->getConnection();
        $unreportedRows = $connection->fetchAllAssociative(
            'SELECT `id`, `state` FROM `' . $this->getTableName() . '` WHERE `rootConversationId` = :rootConversationId AND `reportedAt` IS NULL FOR UPDATE',
            ['rootConversationId' => $rootConversationId]
        );
        if ($unreportedRows === []) {
            return [];
        }
        $connection->executeStatement(
            'UPDATE `' . $this->getTableName() . '` SET `reportedAt` = :at, `reportKind` = :reportKind,'
            . ' `state` = CASE WHEN `state` = :running THEN :cancelled ELSE `state` END, `endedAt` = COALESCE(`endedAt`, :at), `nextCheckAt` = NULL,'
            . ' `liveStatus` = NULL, `updated` = :at WHERE `rootConversationId` = :rootConversationId AND `reportedAt` IS NULL',
            [
                'at' => $this->formatMoment($at),
                'reportKind' => $reportKind,
                'running' => AgentBackgroundJob::STATE_RUNNING,
                'cancelled' => AgentBackgroundJob::STATE_CANCELLED,
                'rootConversationId' => $rootConversationId,
            ]
        );
        $runningJobIds = [];
        foreach ($unreportedRows as $unreportedRow) {
            DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentBackgroundJob::class, (int)$unreportedRow['id']);
            if ($unreportedRow['state'] === AgentBackgroundJob::STATE_RUNNING) {
                $runningJobIds[] = (int)$unreportedRow['id'];
            }
        }
        return $runningJobIds;
    }

    /**
     * The root's row as the start reads it inside its fenced write: `deletedAt`, `accountId`, `agentSpaceId`; null when
     * the row is gone.
     *
     * @return array<string, mixed>|null
     * @throws Throwable
     */
    protected function readRootConversationRow(int $rootConversationId): ?array
    {
        $rootRow = $this->getConnection()->fetchAssociative(
            'SELECT `deletedAt`, `accountId`, `agentSpaceId` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = :id',
            ['id' => $rootConversationId]
        );
        return $rootRow === false ? null : $rootRow;
    }

    /** @throws Throwable */
    protected function countUnreportedJobsOfRootConversationId(int $rootConversationId): int
    {
        return (int)$this->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM `' . $this->getTableName() . '` WHERE `rootConversationId` = :rootConversationId AND `reportedAt` IS NULL',
            ['rootConversationId' => $rootConversationId]
        );
    }

    /**
     * Every job the root ever started, reported ones included (the cap of a scheduled run); index `rootConversationId, reportedAt`.
     *
     * @throws Throwable
     */
    protected function countJobsOfRootConversationId(int $rootConversationId): int
    {
        return (int)$this->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM `' . $this->getTableName() . '` WHERE `rootConversationId` = :rootConversationId',
            ['rootConversationId' => $rootConversationId]
        );
    }

    /**
     * The root's jobs (every kind, reported ones included) started at or after the owner's newest text message in the
     * root (role USER, author USER, not truncated); every job of the root when the owner never wrote.
     *
     * @throws Throwable
     */
    protected function countJobsStartedSinceNewestOwnerMessage(int $rootConversationId): int
    {
        $messageTableName = DBAIConversationMessageModel::getTableName();
        return (int)$this->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM `' . $this->getTableName() . '` WHERE `rootConversationId` = :rootConversationId'
            . " AND `startedAt` >= COALESCE((SELECT MAX(`{$messageTableName}`.`created`) FROM `{$messageTableName}`"
            . " WHERE `{$messageTableName}`.`aiConversationId` = :rootConversationId AND `{$messageTableName}`.`role` = :userRole"
            . " AND `{$messageTableName}`.`authorType` = :userAuthor AND `{$messageTableName}`.`messageType` = :textType"
            . " AND `{$messageTableName}`.`truncatedAt` IS NULL), `startedAt`)",
            [
                'rootConversationId' => $rootConversationId,
                'userRole' => AIConversationMessage::ROLE_USER,
                'userAuthor' => AIConversationMessage::AUTHOR_USER,
                'textType' => AIConversationMessage::MESSAGE_TEXT,
            ]
        );
    }

    /**
     * The strict INSERT of a new row (rights lifted: with the rights on nothing is created).
     *
     * @throws Throwable
     */
    protected function insertJobRow(AgentBackgroundJob $agentBackgroundJob): void
    {
        // the label of a private conversation's job is stored encoded; the loaded job keeps the text
        $labelText = $agentBackgroundJob->label ?? null;
        $agentBackgroundJob->label = $this->contentCodecService()->encodeText(
            (int)$agentBackgroundJob->rootConversationId,
            $labelText,
            AIConversationContentFields::BACKGROUND_JOB_LABEL
        );
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentBackgroundJob->insert();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
            $agentBackgroundJob->label = $labelText;
        }
    }

    /**
     * The stored form of a live note: encoded for a private conversation (by the job's root conversation id, never a
     * stand-in), the note itself for an open one; no note while a private conversation is locked (the state still
     * moves, no text is written).
     */
    protected function encodeLiveNoteOfJob(AgentBackgroundJob $agentBackgroundJob, ?string $liveNote): ?string
    {
        try {
            return $this->contentCodecService()->encodeText((int)$agentBackgroundJob->rootConversationId, $liveNote, AIConversationContentFields::BACKGROUND_JOB_LIVE_NOTE);
        } catch (AIConversationContentLockedException) {
            return null;
        }
    }

    protected function contentCodecService(): AIConversationContentCodecService
    {
        /** @var AIConversationContentCodecService $aIConversationContentCodecService */
        $aIConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aIConversationContentCodecService;
    }

    /** @throws Throwable */
    protected function findRunningJobsWithCheckOverdueBefore(DateTime $overdueBefore, int $limit): AgentBackgroundJobs
    {
        $queryBuilder = $this->createJobsQueryBuilder();
        $alias = DBAgentBackgroundJobs::getBaseModelAlias();
        $queryBuilder->andWhere("{$alias}.state = :running")
            ->andWhere("{$alias}.nextCheckAt < :overdueBefore")
            ->setParameter('running', AgentBackgroundJob::STATE_RUNNING)
            ->setParameter('overdueBefore', $this->formatMoment($overdueBefore))
            ->orderBy("{$alias}.nextCheckAt", 'ASC')
            ->setMaxResults($limit);
        return $this->findJobsByQueryBuilder($queryBuilder);
    }

    /** @throws Throwable */
    protected function findRunningUncheckedJobsPastDeadline(DateTime $now, int $limit): AgentBackgroundJobs
    {
        $queryBuilder = $this->createJobsQueryBuilder();
        $alias = DBAgentBackgroundJobs::getBaseModelAlias();
        $queryBuilder->andWhere("{$alias}.state = :running")
            ->andWhere("{$alias}.deadlineAt < :now")
            ->andWhere("{$alias}.nextCheckAt IS NULL")
            ->setParameter('running', AgentBackgroundJob::STATE_RUNNING)
            ->setParameter('now', $this->formatMoment($now))
            ->orderBy("{$alias}.deadlineAt", 'ASC')
            ->setMaxResults($limit);
        return $this->findJobsByQueryBuilder($queryBuilder);
    }

    /**
     * @param int[] $agentBackgroundJobIds
     * @throws Throwable
     */
    protected function findJobsByIds(array $agentBackgroundJobIds): AgentBackgroundJobs
    {
        if ($agentBackgroundJobIds === []) {
            return AgentBackgroundJobs::newInstance();
        }
        $queryBuilder = $this->createJobsQueryBuilder();
        $alias = DBAgentBackgroundJobs::getBaseModelAlias();
        $queryBuilder->andWhere("{$alias}.id IN (:agentBackgroundJobIds)")
            ->setParameter('agentBackgroundJobIds', array_values($agentBackgroundJobIds))
            ->orderBy("{$alias}.id", 'ASC');
        return $this->findJobsByQueryBuilder($queryBuilder);
    }

    protected function createJobsQueryBuilder(): DoctrineQueryBuilder
    {
        return DBAgentBackgroundJobs::createQueryBuilder();
    }

    /**
     * The set of a query, read past the registry cache (a job's row changes under every check) with the rights lifted
     * (every read is scoped by the caller: a root it holds, a reaper pass); never null.
     *
     * @throws Throwable
     */
    protected function findJobsByQueryBuilder(DoctrineQueryBuilder $queryBuilder): AgentBackgroundJobs
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentBackgroundJobs = $this->getEntitySetRepoClassInstance()->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentBackgroundJobs instanceof AgentBackgroundJobs ? $agentBackgroundJobs : AgentBackgroundJobs::newInstance();
    }

    /** The process registry forgets the job's row after a statement of this service changed it. */
    protected function forgetJobInRegistry(AgentBackgroundJob $agentBackgroundJob): void
    {
        if (isset($agentBackgroundJob->id)) {
            DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentBackgroundJob::class, (int)$agentBackgroundJob->id);
        }
    }

    protected function getConnection(): Connection
    {
        return EntityManagerFactory::getInstance()->getConnection();
    }

    protected function getTableName(): string
    {
        return (string)DBAgentBackgroundJobModel::getTableName();
    }

    // ---- collaborators, resolved inline (a test double replaces them) ----

    protected function providersService(): AgentBackgroundJobProvidersService
    {
        /** @var AgentBackgroundJobProvidersService $agentBackgroundJobProvidersService */
        $agentBackgroundJobProvidersService = DDDService::instance()->getService(AgentBackgroundJobProvidersService::class);
        return $agentBackgroundJobProvidersService;
    }

    protected function notificationsService(): AgentBackgroundJobNotificationsService
    {
        /** @var AgentBackgroundJobNotificationsService $agentBackgroundJobNotificationsService */
        $agentBackgroundJobNotificationsService = DDDService::instance()->getService(AgentBackgroundJobNotificationsService::class);
        return $agentBackgroundJobNotificationsService;
    }

    protected function messagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }

    protected function runClaimsService(): AIConversationRunClaimsService
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        return $aIConversationRunClaimsService;
    }

    protected function conversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        return $aIConversationsService;
    }

    protected function realtimeSignalService(): AIConversationRealtimeSignalService
    {
        /** @var AIConversationRealtimeSignalService $aIConversationRealtimeSignalService */
        $aIConversationRealtimeSignalService = DDDService::instance()->getService(AIConversationRealtimeSignalService::class);
        return $aIConversationRealtimeSignalService;
    }
}
