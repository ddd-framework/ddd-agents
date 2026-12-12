<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\BackgroundJobs;

use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobEndNotification;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobReading;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\MessageHandlers\AIConversationResumeMessage;
use DDD\Domain\AI\Services\Conversations\AgentToolResultScreeningService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Infrastructure\Services\Service;
use DDD\Presentation\Mcp\Agents\AgentConsoleStream;
use Psr\Log\LogLevel;
use RuntimeException;
use Throwable;

/**
 * The report of a background job's end into its root, exactly once: the stamp `reportedAt` and the signal row are
 * written in one claim-fenced write of the root (pattern
 * {@see \DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationNotificationsService}); a job whose root is
 * gone or deleted is stamped `CONVERSATION_DELETED` without a row. Lost reports are delivered at the turn head and by the
 * reaper; on a synchronous drive the step waits for the root's jobs and reports them into the running turn.
 *
 * Written by a process that does not drive the root (the check worker, the reaper, a provider that reports itself):
 * an INBOUND writer. The row is written WAITING ({@see AIConversationMessagesService::persistSignalWaitingForRunningTurn()}):
 * a running root takes it at its next model call, an idle one is resumed when the end wakes it.
 */
class AgentBackgroundJobNotificationsService extends Service
{
    use AITraceLogTrait;

    /**
     * Stamps `reportedAt` / `reportKind` (conditional on `reportedAt IS NULL`) and writes the signal row
     * (`BACKGROUND_JOB_ENDED` or `…_WITHOUT_RESUME`) in one fenced write of the root; a waking end then records the
     * inbound activity, publishes RUNNING and resumes an idle root.
     *
     * @param string $reportKind {@see AgentBackgroundJob::REPORT_KIND_NOTIFICATION} or `…_OWNER_STOP`
     * @return bool false: a stop or another chain stamped first; nothing was written
     * @throws Throwable
     */
    public function notifyRootOfJobEnd(AgentBackgroundJob $agentBackgroundJob, string $reportKind = AgentBackgroundJob::REPORT_KIND_NOTIFICATION): bool
    {
        $agentBackgroundJobsService = $this->jobsService();
        $rootConversationId = (int)$agentBackgroundJob->rootConversationId;
        $storedRootConversation = $this->findStoredConversation($rootConversationId);
        if ($storedRootConversation === null || (isset($storedRootConversation->deletedAt) && $storedRootConversation->deletedAt !== null)) {
            $agentBackgroundJobsService->stampJobReported($agentBackgroundJob, AgentBackgroundJob::REPORT_KIND_CONVERSATION_DELETED, $agentBackgroundJobsService->createNow());
            return false;
        }
        $this->screenMarkedOutcomeBeforeNotification($agentBackgroundJob, $storedRootConversation);
        // a platform row of the root, whoever ends the job: the check handler (rights lifted), the browser worker and
        // an admin's stop (rights of the caller) — the caller's rights decided the stop or end already
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $rootConversation = $this->buildRootConversationForRowWrites($rootConversationId);
            $messagesService = $this->messagesService();
            $writeScope = $messagesService->openClaimFencedWrite($rootConversation, null);
            try {
                $notificationMessage = $this->writeNotificationRowIfUnreported($rootConversation, $agentBackgroundJob, $reportKind);
            } catch (Throwable $notificationFailure) {
                $messagesService->rollBackClaimFencedWrite($writeScope, $notificationFailure);
            }
            $messagesService->commitClaimFencedWrite($writeScope);
            if ($notificationMessage === null) {
                return false;
            }
            $this->aiTrace('backgroundJob.notified', [
                'agentBackgroundJobId' => $agentBackgroundJob->id ?? null,
                'rootConversationId' => $rootConversationId,
                'reportKind' => $reportKind,
                'resumesConversation' => $agentBackgroundJob->resumesConversation(),
            ]);
            if ($agentBackgroundJob->resumesConversation()) {
                $this->resumeRootForNotification($rootConversation, $storedRootConversation);
            } else {
                $this->publishRunningStatusWhileWorkWakes($storedRootConversation);
            }
            return true;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Turn head of a root: reports its ended, unreported jobs — those with an outcome at once, those without one after
     * `outcomeCollectGraceSeconds` (their outcome is collected first). A failed read or report is logged; the turn goes on
     * (the reaper delivers what is left).
     *
     * @return int The jobs reported
     */
    public function deliverLostNotificationsOfRoot(AIConversation $rootConversation): int
    {
        if (!isset($rootConversation->id) || !$this->isRootConversation($rootConversation)) {
            return 0;
        }
        $agentBackgroundJobsService = $this->jobsService();
        try {
            $endedWithoutOutcomeBefore = DateTime::fromTimestamp($agentBackgroundJobsService->createNow()->getTimestamp() - $agentBackgroundJobsService->getOutcomeCollectGraceSeconds());
            $lostReportJobs = $agentBackgroundJobsService->findEndedUnreportedJobsOfRootConversation($rootConversation, $endedWithoutOutcomeBefore);
        } catch (Throwable $readFailure) {
            $this->logFailure($readFailure, 'the lost reports of a root could not be read', null, ['rootConversationId' => $rootConversation->id]);
            return 0;
        }
        return $this->reportEndedJobs($lostReportJobs);
    }

    /**
     * Reaper: jobs that ended more than `outcomeCollectGraceSeconds` ago and are still unreported get their outcome
     * collected when it is missing, then their report. At most 200 rows per pass; a row that fails is logged and the
     * others go on.
     *
     * @return int The jobs reported
     * @throws Throwable The rows could not be read
     */
    public function notifyUnreportedJobEnds(): int
    {
        $agentBackgroundJobsService = $this->jobsService();
        $endedBefore = DateTime::fromTimestamp($agentBackgroundJobsService->createNow()->getTimestamp() - $agentBackgroundJobsService->getOutcomeCollectGraceSeconds());
        return $this->reportEndedJobs($agentBackgroundJobsService->findUnreportedJobsEndedBefore($endedBefore));
    }

    /**
     * The synchronous drive (console, evaluation; no run token): at the end of a step of the root, waits for each
     * unreported job of the root in the check steps (2, 5, 10, 30 s) until its end or its deadline, ends it, stamps it
     * `SYNCHRONOUS_STEP` and writes the notification as a signal row of the running turn, which the next model call of
     * the same turn reads.
     *
     * @throws AgentRunClaimLostException the run claim was lost while a claim-fenced write ran
     * @throws Throwable
     */
    public function appendNotificationsOfJobsEndedInSynchronousStep(
        AgentRun $agentRun,
        AIConversation $rootConversation,
        AgentTransientMessageIds $transientMessageIds,
        ?AgentConsoleStream $consoleStream,
        bool $emitRealtimeSignal
    ): void {
        if (!isset($rootConversation->id) || !$this->isRootConversation($rootConversation) || !$rootConversation->hasBackgroundJobHistory()) {
            return;
        }
        $agentBackgroundJobsService = $this->jobsService();
        foreach ($agentBackgroundJobsService->findUnreportedJobsOfRootConversation($rootConversation)->getElements() as $unreportedJob) {
            $endedJob = $this->waitForEndOfJobInProcess($unreportedJob);
            if ($endedJob === null || !$endedJob->hasEnded() || $endedJob->isReported()) {
                continue;
            }
            if (($endedJob->outcome ?? null) === null) {
                $agentBackgroundJobsService->collectAndStoreOutcomeOfEndedJob($endedJob);
            }
            $this->screenMarkedOutcomeBeforeNotification($endedJob, $rootConversation);
            $reportedAt = $agentBackgroundJobsService->createNow();
            if (!$agentBackgroundJobsService->stampJobReported($endedJob, AgentBackgroundJob::REPORT_KIND_SYNCHRONOUS_STEP, $reportedAt)) {
                continue;
            }
            $agentBackgroundJobEndNotification = $this->buildNotification($rootConversation, $endedJob, $reportedAt);
            $notificationMessage = $this->messagesService()->appendNewMessage(
                $rootConversation,
                $transientMessageIds,
                AIConversationMessage::MESSAGE_SIGNAL,
                $agentBackgroundJobEndNotification->text,
                role: AIConversationMessage::ROLE_SYSTEM,
                authorType: AIConversationMessage::AUTHOR_AGENT,
                signalSource: static::findSignalSourceOfJob($endedJob)
            );
            $this->messagesService()->persistMessageUnderRun($agentRun, $notificationMessage, $consoleStream, $emitRealtimeSignal);
        }
    }

    /**
     * The outcome of a job reaches the model in its notification instead of a tool result, so its third-party text is
     * screened like the tool result of the same call would be: the passages the provider marked
     * ({@see ToolResultUntrustedSegments::wrap()}, e.g. the output of a background command) go through the injection
     * screening of tool results ({@see AgentToolResultScreeningService::findScreeningOutcomeOfMarkedTextForConversation()},
     * site `toolResultInjection` of the root). Under the site mode `on` a flagged outcome is replaced — for the
     * notification; the stored outcome stays for the admin — by the removal notice of a tool result
     * ({@see ToolCall::RESULT_REMOVED_FOR_SECURITY}); `shadow` only records the verdict, `off` asks nothing. An outcome
     * without marks is not screened (a provider marks what it did not write itself). The screening runs before the
     * claim-fenced write, never under its locks; a failure keeps the outcome as it is (like a `failed` verdict of a tool
     * result) and is logged.
     */
    protected function screenMarkedOutcomeBeforeNotification(AgentBackgroundJob $agentBackgroundJob, AIConversation $rootConversation): void
    {
        $agentBackgroundJobOutcome = $agentBackgroundJob->outcome ?? null;
        if (!$agentBackgroundJobOutcome instanceof AgentBackgroundJobOutcome
            || !ToolResultUntrustedSegments::containsMarkedSegment((string)($agentBackgroundJobOutcome->text ?? ''))
        ) {
            return;
        }
        try {
            $siteMode = AgentDecisionModelSettings::current()->siteModeForConversation(AgentDecisionModelSettings::SITE_TOOL_RESULT_INJECTION, $rootConversation);
            if ($siteMode === AgentDecisionModelSettings::MODE_OFF) {
                return;
            }
            $screeningOutcome = $this->screeningService()->findScreeningOutcomeOfMarkedTextForConversation(
                (string)($agentBackgroundJob->toolName ?? $agentBackgroundJob->kind ?? ''),
                (string)$agentBackgroundJobOutcome->text,
                $rootConversation
            );
        } catch (Throwable $screeningFailure) {
            $this->logFailure($screeningFailure, 'the outcome of a background job was not screened', $agentBackgroundJob);
            return;
        }
        $removesOutcome = $screeningOutcome->flagsInjection() && $siteMode === AgentDecisionModelSettings::MODE_ON;
        $this->aiTrace('backgroundJob.outcomeScreened', [
            'agentBackgroundJobId' => $agentBackgroundJob->id ?? null,
            'rootConversationId' => $agentBackgroundJob->rootConversationId ?? null,
            'chunks' => $screeningOutcome->chunkCount,
            'answeredChunks' => $screeningOutcome->answeredChunkCount,
            'injectionProbability' => $screeningOutcome->highestInjectionProbability,
            'siteMode' => $siteMode,
            'removed' => $removesOutcome,
            'error' => $screeningOutcome->errorMessage,
        ]);
        if ($removesOutcome) {
            $agentBackgroundJob->outcome = AgentBackgroundJobOutcome::create(
                ToolCall::RESULT_REMOVED_FOR_SECURITY,
                null,
                $agentBackgroundJobOutcome->exitCode ?? null,
                $agentBackgroundJobOutcome->runSeconds ?? null
            );
        }
    }

    /** The signal source of a job's notification: `BACKGROUND_JOB_ENDED` when its end wakes the root, else `…_WITHOUT_RESUME`. */
    public static function findSignalSourceOfJob(AgentBackgroundJob $agentBackgroundJob): string
    {
        return $agentBackgroundJob->resumesConversation()
            ? AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED
            : AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_WITHOUT_RESUME;
    }

    /**
     * The notification of one ended job: the sub-agent that started it (from the root's sub-agent records), the root's
     * other unfinished sub-agents and its other unreported waking jobs for the "Still running:" line.
     *
     * @throws Throwable
     */
    public function buildNotification(AIConversation $rootConversation, AgentBackgroundJob $agentBackgroundJob, DateTime $now): AgentBackgroundJobEndNotification
    {
        $recordsOfRoot = $this->findSubAgentRecordsOfRoot($rootConversation);
        $startedBySubAgentName = null;
        if ($agentBackgroundJob->wasStartedBySubAgent()) {
            foreach ($recordsOfRoot->getElements() as $subAgentRecord) {
                if ((int)($subAgentRecord->childConversationId ?? 0) === (int)$agentBackgroundJob->startedByConversationId) {
                    $startedBySubAgentName = $subAgentRecord->buildName();
                    break;
                }
            }
        }
        $otherUnreportedBackgroundJobs = AgentBackgroundJobs::newInstance();
        foreach ($this->findUnreportedJobsOfRoot($rootConversation)->getElements() as $unreportedJob) {
            if ((int)($unreportedJob->id ?? 0) !== (int)($agentBackgroundJob->id ?? 0) && $unreportedJob->resumesConversation()) {
                $otherUnreportedBackgroundJobs->add($unreportedJob);
            }
        }
        return AgentBackgroundJobEndNotification::buildFor(
            $agentBackgroundJob,
            $startedBySubAgentName,
            $recordsOfRoot->getUnfinished(),
            $otherUnreportedBackgroundJobs,
            $now
        );
    }

    /**
     * Reports each ended, unreported job (outcome collected first when missing; a job the owner stopped is reported as
     * such); one that fails is logged and the others go on.
     *
     * @return int The jobs reported
     */
    protected function reportEndedJobs(AgentBackgroundJobs $endedJobs): int
    {
        $reportedCount = 0;
        foreach ($endedJobs->getElements() as $endedJob) {
            try {
                $this->actAsAccountOfJob($endedJob);
                // the owner's stop names itself in its own statement (`reportKind = OWNER_STOP` while unreported); a
                // CANCELLED a provider reported goes the normal way, its outcome collected
                $isOwnerStop = $endedJob->state === AgentBackgroundJob::STATE_CANCELLED
                    && ($endedJob->reportKind ?? null) === AgentBackgroundJob::REPORT_KIND_OWNER_STOP;
                // a stop or a deadline whose process died before the provider's cancel: the cancel is asked again
                // (idempotent) before the report, after which the job is no stop's or reaper's any more
                $this->cancelWorkOfStoppedJobAgain($endedJob);
                if (($endedJob->outcome ?? null) === null && !$isOwnerStop) {
                    $this->jobsService()->collectAndStoreOutcomeOfEndedJob($endedJob);
                }
                $reportKind = $isOwnerStop ? AgentBackgroundJob::REPORT_KIND_OWNER_STOP : AgentBackgroundJob::REPORT_KIND_NOTIFICATION;
                if ($this->notifyRootOfJobEnd($endedJob, $reportKind)) {
                    $reportedCount++;
                }
            } catch (Throwable $reportFailure) {
                $this->logFailure($reportFailure, 'the lost report of a background job was not written', $endedJob);
            }
        }
        return $reportedCount;
    }

    /**
     * The stamp and the signal row, inside the fenced write on the root: null when the job had been reported already
     * (a stop, another chain) — nothing written.
     *
     * @throws Throwable
     */
    protected function writeNotificationRowIfUnreported(AIConversation $rootConversation, AgentBackgroundJob $agentBackgroundJob, string $reportKind): ?AIConversationMessage
    {
        $reportedAt = $this->jobsService()->createNow();
        // read under the root's row lock the fence holds, the lock the owner's delete takes for its mark and its stamp:
        // a root deleted after the read before the fence gets no row
        if ($this->isRootDeletedInsideTheFence((int)$rootConversation->id)) {
            $this->jobsService()->stampJobReported($agentBackgroundJob, AgentBackgroundJob::REPORT_KIND_CONVERSATION_DELETED, $reportedAt);
            return null;
        }
        if (!$this->jobsService()->stampJobReported($agentBackgroundJob, $reportKind, $reportedAt)) {
            return null;
        }
        $agentBackgroundJobEndNotification = $this->buildNotification($rootConversation, $agentBackgroundJob, $reportedAt);
        $notificationMessage = AIConversationMessage::newInstance();
        $rootConversation->appendMessage(
            $notificationMessage,
            AIConversationMessage::MESSAGE_SIGNAL,
            $agentBackgroundJobEndNotification->text,
            AIConversationMessage::ROLE_SYSTEM,
            AIConversationMessage::AUTHOR_AGENT,
            signalSource: static::findSignalSourceOfJob($agentBackgroundJob)
        );
        // never merged into another waiting row: two ends are two notifications
        $this->messagesService()->persistSignalWaitingForRunningTurn($rootConversation, $notificationMessage, false);
        return $notificationMessage;
    }

    /**
     * Whether the root carries the owner's delete mark, read inside the fenced write (whose transaction holds the root's
     * row lock); a gone row counts as deleted.
     *
     * @throws Throwable
     */
    protected function isRootDeletedInsideTheFence(int $rootConversationId): bool
    {
        $row = EntityManagerFactory::getInstance()->getConnection()->fetchAssociative(
            'SELECT `deletedAt` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = :id',
            ['id' => $rootConversationId]
        );
        return $row === false || ($row['deletedAt'] ?? null) !== null;
    }

    /**
     * After the commit of a waking notification: the inbound activity stamp, the realtime RUNNING tick and ONE resume
     * when no live claim drives the root — only while the root is not terminal. A failed stamp or tick is logged; a lost
     * resume is found again through the stamped inbound activity.
     */
    protected function resumeRootForNotification(AIConversation $rootConversation, AIConversation $storedRootConversation): void
    {
        $runClaimsService = $this->runClaimsService();
        $rootRunState = $runClaimsService->findRunStateById((int)$rootConversation->id);
        if ($rootRunState === null || AIConversationRunState::of($rootRunState)->isTerminal()) {
            return;
        }
        try {
            $this->conversationsService()->recordInboundMessageActivity($rootConversation, startsATurn: false);
            $this->realtimeSignalService()->publishChangeSignal($storedRootConversation, AIConversationRealtimeSignalService::STATUS_RUNNING);
        } catch (Throwable $activityFailure) {
            $this->logFailure($activityFailure, 'the inbound activity or the realtime tick of a notification failed', null, ['rootConversationId' => $rootConversation->id]);
        }
        if ($runClaimsService->hasLiveRunClaim($rootConversation)) {
            // the running loop takes the waiting row at its next model call; every release path re-checks waiting rows
            return;
        }
        $this->dispatchRootResume((int)$rootConversation->id);
    }

    /** A notification without waking: RUNNING is published only while other work whose end wakes the root still runs. */
    protected function publishRunningStatusWhileWorkWakes(AIConversation $storedRootConversation): void
    {
        try {
            // always a tick: a second window still showing "running" after the owner stopped the last waking job (or after
            // the last job ended without waking) learns the root is idle; RUNNING while work wakes it or a turn holds it
            $freshRootConversation = $this->findStoredConversation((int)$storedRootConversation->id) ?? $storedRootConversation;
            $isHeldByATurn = ($freshRootConversation->runToken ?? null) !== null || $freshRootConversation->getRunState()->isNonTerminal();
            $status = $isHeldByATurn || $this->wakingWorkService()->hasUnfinishedWorkThatWakes($freshRootConversation)
                ? AIConversationRealtimeSignalService::STATUS_RUNNING
                : AIConversationRealtimeSignalService::STATUS_IDLE;
            $this->realtimeSignalService()->publishChangeSignal($freshRootConversation, $status);
        } catch (Throwable $publishFailure) {
            $this->logFailure($publishFailure, 'the realtime tick of a notification without waking failed', null, ['rootConversationId' => $storedRootConversation->id ?? null]);
        }
    }

    /**
     * The in-process wait of the synchronous drive for one job: reads its provider in the check steps until it ends or
     * passes its deadline (then cancelled and TIMED_OUT); a provider that reports itself is waited for by rereading the
     * row. Returns the job after its end (null: the row is gone), whoever ended it.
     *
     * @throws Throwable
     */
    protected function waitForEndOfJobInProcess(AgentBackgroundJob $agentBackgroundJob): ?AgentBackgroundJob
    {
        $agentBackgroundJobsService = $this->jobsService();
        $waitCount = 0;
        while ($agentBackgroundJob->isRunning()) {
            $now = $agentBackgroundJobsService->createNow();
            $agentBackgroundJobProvider = $this->providersService()->findProviderOfKind((string)$agentBackgroundJob->kind);
            if ($agentBackgroundJobProvider === null) {
                $agentBackgroundJob->liveNote = 'no installed module knows background jobs of the kind "' . $agentBackgroundJob->kind . '"';
                $agentBackgroundJobsService->claimEndOfJob($agentBackgroundJob, AgentBackgroundJob::STATE_LOST);
                break;
            }
            if ($now->getTimestamp() > $agentBackgroundJob->deadlineAt->getTimestamp()) {
                // the end first: the provider's cancel sees the job TIMED_OUT
                if ($agentBackgroundJobsService->claimEndOfJob($agentBackgroundJob, AgentBackgroundJob::STATE_TIMED_OUT)) {
                    $this->cancelWorkLoggingFailure($agentBackgroundJobProvider, $agentBackgroundJob);
                }
                break;
            }
            $agentBackgroundJobReading = $agentBackgroundJobProvider->isObservedByReading()
                ? $agentBackgroundJobProvider->readState($agentBackgroundJob)
                : AgentBackgroundJobReading::running();
            if ($agentBackgroundJobReading->hasEnded()) {
                if ($agentBackgroundJobReading->note !== null) {
                    $agentBackgroundJob->liveNote = mb_substr($agentBackgroundJobReading->note, 0, AgentBackgroundJobsService::LIVE_NOTE_MAX_LENGTH);
                }
                $agentBackgroundJobsService->claimEndOfJob($agentBackgroundJob, (string)$agentBackgroundJobReading->endState);
                break;
            }
            $waitCount++;
            $delaySeconds = AgentBackgroundJobsService::chooseNextCheckDelaySeconds($waitCount, $agentBackgroundJobReading, $now);
            $secondsUntilDeadline = $agentBackgroundJob->deadlineAt->getTimestamp() - $now->getTimestamp() + 1;
            $this->pauseSeconds(max(1, min($delaySeconds, $secondsUntilDeadline)));
            $rereadJob = $agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
            if ($rereadJob === null) {
                return null;
            }
            $agentBackgroundJob = $rereadJob;
        }
        // the end claim may have been lost to a stop or another chain: the row says how the job ended and whether it
        // was reported
        return $agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
    }

    /** The pause between two readings of the synchronous wait; a test double records it instead of sleeping. */
    protected function pauseSeconds(int $seconds): void
    {
        sleep($seconds);
    }

    /**
     * The provider's cancel of a job a stop or its deadline ended (CANCELLED, TIMED_OUT) and that is still unreported: the
     * stop's process may have died between its state change and the cancel. Every provider's cancel is idempotent.
     */
    protected function cancelWorkOfStoppedJobAgain(AgentBackgroundJob $agentBackgroundJob): void
    {
        if (!in_array($agentBackgroundJob->state ?? null, [AgentBackgroundJob::STATE_CANCELLED, AgentBackgroundJob::STATE_TIMED_OUT], true)) {
            return;
        }
        try {
            $agentBackgroundJobProvider = $this->providersService()->findProviderOfKind((string)$agentBackgroundJob->kind);
        } catch (Throwable $providerLookupFailure) {
            $this->logFailure($providerLookupFailure, 'the provider of a stopped background job could not be found', $agentBackgroundJob);
            return;
        }
        if ($agentBackgroundJobProvider !== null) {
            $this->cancelWorkLoggingFailure($agentBackgroundJobProvider, $agentBackgroundJob);
        }
    }

    /** The provider's cancel; a failure is logged (the end is written all the same). */
    protected function cancelWorkLoggingFailure(AgentBackgroundJobProviderInterface $agentBackgroundJobProvider, AgentBackgroundJob $agentBackgroundJob): void
    {
        try {
            $agentBackgroundJobProvider->cancel($agentBackgroundJob);
        } catch (Throwable $cancelFailure) {
            $this->logFailure($cancelFailure, 'the work of a background job could not be cancelled', $agentBackgroundJob);
        }
    }

    /** Whether the conversation is the root of its delegation tree (jobs belong to roots only). */
    protected function isRootConversation(AIConversation $conversation): bool
    {
        $rootConversationId = $conversation->rootConversationId ?? null;
        return $rootConversationId === null || (int)$rootConversationId === (int)($conversation->id ?? 0);
    }

    /** Acts as the account of the job (the reaper passes run without one). */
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
     * The stored conversation (no registry cache, rights lifted); null when it is gone.
     *
     * @throws Throwable
     */
    protected function findStoredConversation(int $conversationId): ?AIConversation
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $storedConversation = $this->conversationsService()->find($conversationId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $storedConversation instanceof AIConversation ? $storedConversation : null;
    }

    /**
     * A bare root for the row writers: its id and an empty loaded set — the signal row is then always anchored above the
     * persisted newest index, and no message window is lazy-loaded.
     */
    protected function buildRootConversationForRowWrites(int $rootConversationId): AIConversation
    {
        $rootConversation = AIConversation::newInstance();
        $rootConversation->id = $rootConversationId;
        $rootConversation->messages = AIConversationMessages::newInstance();
        return $rootConversation;
    }

    /** @throws Throwable */
    protected function findSubAgentRecordsOfRoot(AIConversation $rootConversation): DelegationSubAgentRecords
    {
        return $this->messagesService()->findSubAgentRecordsOfConversation($rootConversation);
    }

    /** @throws Throwable */
    protected function findUnreportedJobsOfRoot(AIConversation $rootConversation): AgentBackgroundJobs
    {
        return $this->jobsService()->findUnreportedJobsOfRootConversation($rootConversation);
    }

    /** Dispatch the root's resume, under the account of the process (the job's). */
    protected function dispatchRootResume(int $rootConversationId): void
    {
        (new AIConversationResumeMessage($rootConversationId))->dispatch();
    }

    /**
     * Logs a failure that must not stop the caller to the issues log of the application.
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
        $issuesLogService->logThrowable(
            new RuntimeException('Background jobs: ' . $what . ' — ' . $failure->getMessage(), 0, $failure),
            LogLevel::WARNING,
            $context,
            false,
            IssuesLogService::LOG_MESSAGE_SECTION_MESSENGER
        );
        $this->aiTrace('backgroundJob.failure', $context + ['what' => $what, 'error' => $failure->getMessage()]);
    }

    // ---- collaborators, resolved inline (a test double replaces them) ----

    protected function jobsService(): AgentBackgroundJobsService
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        return $agentBackgroundJobsService;
    }

    protected function providersService(): AgentBackgroundJobProvidersService
    {
        /** @var AgentBackgroundJobProvidersService $agentBackgroundJobProvidersService */
        $agentBackgroundJobProvidersService = DDDService::instance()->getService(AgentBackgroundJobProvidersService::class);
        return $agentBackgroundJobProvidersService;
    }

    protected function wakingWorkService(): AgentWakingWorkService
    {
        /** @var AgentWakingWorkService $agentWakingWorkService */
        $agentWakingWorkService = DDDService::instance()->getService(AgentWakingWorkService::class);
        return $agentWakingWorkService;
    }

    protected function screeningService(): AgentToolResultScreeningService
    {
        /** @var AgentToolResultScreeningService $agentToolResultScreeningService */
        $agentToolResultScreeningService = DDDService::instance()->getService(AgentToolResultScreeningService::class);
        return $agentToolResultScreeningService;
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
