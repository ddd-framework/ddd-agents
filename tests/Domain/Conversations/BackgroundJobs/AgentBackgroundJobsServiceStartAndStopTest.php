<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobAdmission;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobStart;
use DDD\Domain\AI\Exceptions\Conversations\AgentBackgroundJobRefusedException;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithInMemoryRows;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\RecordingBackgroundJobProvider;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The admission table (every refusal in its order), the start (fields from the provenance, the deadline cap, the first
 * check only with a run token, the fence), the stops by the agent and the owner, the stamp of a stopped conversation
 * and the state note.
 */
class AgentBackgroundJobsServiceStartAndStopTest extends UnitTestCase
{
    public const int ROOT_ID = 10;
    public const int CHILD_ID = 11;

    protected RecordingBackgroundJobProvider $recordingBackgroundJobProvider;

    protected AgentBackgroundJobsServiceWithInMemoryRows $agentBackgroundJobsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->recordingBackgroundJobProvider = new RecordingBackgroundJobProvider();
        $this->agentBackgroundJobsService = new AgentBackgroundJobsServiceWithInMemoryRows($this->recordingBackgroundJobProvider);
        $this->agentBackgroundJobsService->conversationRows[self::ROOT_ID] = ['deletedAt' => null, 'accountId' => 7, 'agentSpaceId' => 3];
        $this->agentBackgroundJobsService->runTokensByConversationId[self::ROOT_ID] = 'token-root';
        $this->agentBackgroundJobsService->runTokensByConversationId[self::CHILD_ID] = 'token-child';
    }

    public function testAnOrdinaryCallOfTheRootIsAdmitted(): void
    {
        $agentBackgroundJobAdmission = $this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(), $this->recordingBackgroundJobProvider->kind, true);

        self::assertTrue($agentBackgroundJobAdmission->isAdmitted);
        self::assertNull($agentBackgroundJobAdmission->refusalReason);
    }

    public function testEveryRefusalOfTheAdmissionTable(): void
    {
        $kind = $this->recordingBackgroundJobProvider->kind;
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION, $this->agentBackgroundJobsService->decideAdmission(null, $kind, false));
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION, $this->agentBackgroundJobsService->decideAdmission(AgentToolCallProvenance::forDirectCallWithoutAgent(), $kind, false));
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION, $this->agentBackgroundJobsService->decideAdmission(AgentToolCallProvenance::forEvalHarness(null), $kind, false));
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION, $this->agentBackgroundJobsService->decideAdmission(new AgentToolCallProvenance(), $kind, false));
        $this->storeReportedJobsUpToTheCapOfAScheduledRun($kind);
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_SCHEDULE_RUN, $this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(scheduleId: 5), $kind, false));
        $this->agentBackgroundJobsService->rows = [];
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_DELEGATION_CHILD, $this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(self::CHILD_ID), $kind, true));
        unset($this->agentBackgroundJobsService->runTokensByConversationId[self::ROOT_ID]);
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_SYNCHRONOUS_DRIVE, $this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(), $kind, true));
        $this->agentBackgroundJobsService->runTokensByConversationId[self::ROOT_ID] = 'token-root';
        $missingProviderAdmission = $this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(), 'module.not.installed', false);
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_PROVIDER_MISSING, $missingProviderAdmission);
        self::assertStringContainsString('module.not.installed', (string)$missingProviderAdmission->refusalText);
        for ($jobNumber = 0; $jobNumber < 8; $jobNumber++) {
            $this->agentBackgroundJobsService->storeRunningJob($kind, self::ROOT_ID);
        }
        $tooManyAdmission = $this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(), $kind, false);
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_TOO_MANY_JOBS, $tooManyAdmission);
        self::assertStringContainsString('stop_background_job', (string)$tooManyAdmission->refusalText);
    }

    public function testAnExplicitStartIsAdmittedInASubAgentAndOnASynchronousDrive(): void
    {
        $kind = $this->recordingBackgroundJobProvider->kind;
        self::assertTrue($this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(self::CHILD_ID), $kind, false)->isAdmitted);
        unset($this->agentBackgroundJobsService->runTokensByConversationId[self::ROOT_ID]);
        self::assertTrue($this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(), $kind, false)->isAdmitted);
    }

    public function testAScheduledRunMayStartJobsUpToItsCap(): void
    {
        $kind = $this->recordingBackgroundJobProvider->kind;
        // a scheduled run starts jobs and detaches calls like any root on the worker path
        self::assertTrue($this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(scheduleId: 5), $kind, true)->isAdmitted);
        self::assertTrue($this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(scheduleId: 5), $kind, false)->isAdmitted);
        // its sub-agent keeps the rules of a sub-agent: no detaching, an explicit start belongs to the run
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_DELEGATION_CHILD, $this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(self::CHILD_ID, 5), $kind, true));
        self::assertTrue($this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(self::CHILD_ID, 5), $kind, false)->isAdmitted);

        // every job the run started counts, reported ones included: one below the cap admits, the cap refuses
        $maxJobsPerRun = $this->agentBackgroundJobsService->getScheduledRunMaxJobsPerRun();
        self::assertSame(AgentBackgroundJobsService::DEFAULT_SCHEDULED_RUN_MAX_JOBS_PER_RUN, $maxJobsPerRun);
        for ($jobNumber = 1; $jobNumber < $maxJobsPerRun; $jobNumber++) {
            $this->storeReportedJob($kind);
        }
        self::assertTrue($this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(scheduleId: 5), $kind, false)->isAdmitted);
        $this->storeReportedJob($kind);
        $capRefusal = $this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(scheduleId: 5), $kind, false);
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_SCHEDULE_RUN, $capRefusal);
        self::assertSame(
            'Not run in the background: this scheduled run has started 20 background jobs already. Do the rest in the foreground, or report what is left for the next run.',
            $capRefusal->refusalText
        );
        // the cap is the run's: a conversation without a schedule is not capped by it
        self::assertTrue($this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(), $kind, false)->isAdmitted);
    }

    public function testTheOwnersStopOfTheLastWakingJobOfARestingScheduledRunBooksTheRun(): void
    {
        $restingRun = AIConversation::newInstance();
        $restingRun->id = self::ROOT_ID;
        $restingRun->scheduleId = 5;
        $restingRun->runToken = null;
        $restingRun->runState = AIConversationRunState::IDLE;
        $this->agentBackgroundJobsService->storedRootForBooking = $restingRun;
        $otherJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);
        $this->agentBackgroundJobsService->rootHasWakingWork = true;

        self::assertTrue($this->agentBackgroundJobsService->stopJobByOwner($this->buildRootConversation(), $otherJob));
        self::assertSame([], $this->agentBackgroundJobsService->bookedStoppedRunIds, 'another job still wakes the run');

        $lastJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);
        $this->agentBackgroundJobsService->rootHasWakingWork = false;
        self::assertTrue($this->agentBackgroundJobsService->stopJobByOwner($this->buildRootConversation(), $lastJob));
        self::assertSame([self::ROOT_ID], $this->agentBackgroundJobsService->bookedStoppedRunIds, 'no turn follows: the run is booked here');
    }

    public function testTheJobsSinceTheOwnersNewestMessageAreCapped(): void
    {
        $kind = $this->recordingBackgroundJobProvider->kind;
        $maxJobsPerOwnerTurn = $this->agentBackgroundJobsService->getMaxJobsPerOwnerTurn();
        self::assertSame(AgentBackgroundJobsService::DEFAULT_MAX_JOBS_PER_OWNER_TURN, $maxJobsPerOwnerTurn);
        for ($jobNumber = 1; $jobNumber < $maxJobsPerOwnerTurn; $jobNumber++) {
            $this->storeReportedJob($kind);
        }
        self::assertTrue($this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(), $kind, false)->isAdmitted);
        $this->storeReportedJob($kind);
        $capRefusal = $this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(), $kind, false);
        self::assertRefused(AgentBackgroundJobAdmission::REFUSAL_REASON_OWNER_TURN_JOBS, $capRefusal);
        self::assertTrue($capRefusal->isRefusedByALimit(), 'a caller runs nothing around the cap');
        self::assertFalse(AgentBackgroundJobAdmission::refused(AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION, 'x')->isRefusedByALimit());
        self::assertFalse(AgentBackgroundJobAdmission::admitted()->isRefusedByALimit());
        self::assertSame(
            'Not started: this conversation started 50 background jobs and wake-ups since the owner\'s last message. '
            . 'Tell the owner where things stand and what is still open; work that repeats belongs in a scheduled task.',
            $capRefusal->refusalText
        );
        // the owner writes: the count starts again
        $this->agentBackgroundJobsService->advanceSeconds(5);
        $this->agentBackgroundJobsService->newestOwnerMessageAt = $this->agentBackgroundJobsService->now;
        self::assertTrue($this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(), $kind, false)->isAdmitted);
    }

    public function testTheRefusalsAreCheckedInTheDeclaredOrder(): void
    {
        // a scheduled run at its cap, inside a sub-agent that would detach: the schedule refusal comes first
        $this->storeReportedJobsUpToTheCapOfAScheduledRun($this->recordingBackgroundJobProvider->kind);
        self::assertRefused(
            AgentBackgroundJobAdmission::REFUSAL_REASON_SCHEDULE_RUN,
            $this->agentBackgroundJobsService->decideAdmission($this->buildProvenance(self::CHILD_ID, 5), 'module.not.installed', true)
        );
        self::assertSame(
            [
                AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION,
                AgentBackgroundJobAdmission::REFUSAL_REASON_SCHEDULE_RUN,
                AgentBackgroundJobAdmission::REFUSAL_REASON_OWNER_TURN_JOBS,
                AgentBackgroundJobAdmission::REFUSAL_REASON_DELEGATION_CHILD,
                AgentBackgroundJobAdmission::REFUSAL_REASON_SYNCHRONOUS_DRIVE,
                AgentBackgroundJobAdmission::REFUSAL_REASON_PROVIDER_MISSING,
                AgentBackgroundJobAdmission::REFUSAL_REASON_TOO_MANY_JOBS,
            ],
            AgentBackgroundJobAdmission::REFUSAL_REASONS
        );
    }

    public function testAStartTakesItsFieldsFromTheProvenanceAndSchedulesTheFirstCheck(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->startJob(
            $this->buildProvenance(),
            AgentBackgroundJobStart::create($this->recordingBackgroundJobProvider->kind, 'sandbox-1:exec-9', 'npm run build', DateTime::fromTimestamp($this->agentBackgroundJobsService->now->getTimestamp() + 600))
        );

        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertSame(self::ROOT_ID, $row->rootConversationId);
        self::assertSame(self::ROOT_ID, $row->startedByConversationId);
        self::assertSame('call-1', $row->toolCallId);
        self::assertSame('runShell', $row->toolName);
        self::assertSame(7, $row->accountId);
        self::assertSame(AgentBackgroundJob::STATE_RUNNING, $row->state);
        self::assertSame(AgentBackgroundJob::DELIVERY_RESUME, $row->delivery);
        self::assertSame(0, $row->checkCount);
        self::assertSame($this->agentBackgroundJobsService->now->getTimestamp() + 2, $row->nextCheckAt->getTimestamp());
        self::assertSame([['agentBackgroundJobId' => (int)$agentBackgroundJob->id, 'nextCheckAt' => $this->agentBackgroundJobsService->formatMoment($row->nextCheckAt), 'delaySeconds' => 2]], $this->agentBackgroundJobsService->dispatchedCheckMessages);
        self::assertSame([self::ROOT_ID], $this->agentBackgroundJobsService->publishedRootIds);
    }

    public function testTheDeadlineIsCutToTheLongestRun(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->startJob(
            $this->buildProvenance(),
            AgentBackgroundJobStart::create($this->recordingBackgroundJobProvider->kind, 'r', 'l', DateTime::fromTimestamp($this->agentBackgroundJobsService->now->getTimestamp() + 99_999))
        );

        self::assertSame($this->agentBackgroundJobsService->now->getTimestamp() + 3600, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->deadlineAt->getTimestamp());
    }

    public function testAWakeUpAtTheLongestRunKeepsItsGraceAfterTheDueTime(): void
    {
        $now = $this->agentBackgroundJobsService->now->getTimestamp();
        $agentBackgroundJob = $this->agentBackgroundJobsService->startJob(
            $this->buildProvenance(),
            AgentBackgroundJobStart::create($this->recordingBackgroundJobProvider->kind, 'r', 'wake', DateTime::fromTimestamp($now + 3600 + 300), dueAt: DateTime::fromTimestamp($now + 3600))
        );

        self::assertSame($now + 3600 + 300, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->deadlineAt->getTimestamp());
    }

    public function testARequestedDeadlineBeforeTheDueGraceIsRaisedToIt(): void
    {
        $now = $this->agentBackgroundJobsService->now->getTimestamp();
        $agentBackgroundJob = $this->agentBackgroundJobsService->startJob(
            $this->buildProvenance(),
            AgentBackgroundJobStart::create($this->recordingBackgroundJobProvider->kind, 'r', 'wake', DateTime::fromTimestamp($now + 600), dueAt: DateTime::fromTimestamp($now + 600))
        );

        self::assertSame($now + 600 + 300, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->deadlineAt->getTimestamp());
    }

    public function testAStartFromASubAgentBelongsToTheRootAndNotesTheCallingConversation(): void
    {
        $childConversation = AIConversation::newInstance();
        $childConversation->id = self::CHILD_ID;
        $agentBackgroundJob = $this->agentBackgroundJobsService->startJob(
            $this->buildProvenance(self::CHILD_ID, null, $childConversation),
            AgentBackgroundJobStart::create($this->recordingBackgroundJobProvider->kind, 'r', 'tests', DateTime::fromTimestamp($this->agentBackgroundJobsService->now->getTimestamp() + 60))
        );

        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertSame(self::ROOT_ID, $row->rootConversationId);
        self::assertSame(self::CHILD_ID, $row->startedByConversationId);
        self::assertTrue($row->wasStartedBySubAgent());
        self::assertTrue($childConversation->hasStartedBackgroundJobInThisStep());
    }

    public function testAStartWithoutAToolCallIsObservedWithoutARunToken(): void
    {
        unset($this->agentBackgroundJobsService->runTokensByConversationId[self::ROOT_ID]);
        $rootConversation = $this->buildRootConversation();
        $rootConversation->accountId = 7;

        $agentBackgroundJob = $this->agentBackgroundJobsService->startJobOfConversation(
            $rootConversation,
            AgentBackgroundJobStart::create($this->recordingBackgroundJobProvider->kind, 'download-5', 'site.zip', DateTime::fromTimestamp($this->agentBackgroundJobsService->now->getTimestamp() + 600))
        );

        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertNull($row->toolCallMessageId);
        self::assertSame(self::ROOT_ID, $row->startedByConversationId);
        self::assertSame(2, $this->agentBackgroundJobsService->dispatchedCheckMessages[0]['delaySeconds'], 'the first check is scheduled without a run token');
    }

    public function testAStartOnASynchronousDriveSchedulesNoCheck(): void
    {
        unset($this->agentBackgroundJobsService->runTokensByConversationId[self::ROOT_ID]);
        $agentBackgroundJob = $this->agentBackgroundJobsService->startJob(
            $this->buildProvenance(),
            AgentBackgroundJobStart::create($this->recordingBackgroundJobProvider->kind, 'r', 'l', DateTime::fromTimestamp($this->agentBackgroundJobsService->now->getTimestamp() + 60))
        );

        self::assertNull($this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->nextCheckAt);
        self::assertSame([], $this->agentBackgroundJobsService->dispatchedCheckMessages);
    }

    public function testAStartAfterTheTurnWasStoppedWritesNothing(): void
    {
        $this->agentBackgroundJobsService->claimLostAtNextStart = true;

        try {
            $this->agentBackgroundJobsService->startJob(
                $this->buildProvenance(),
                AgentBackgroundJobStart::create($this->recordingBackgroundJobProvider->kind, 'r', 'l', DateTime::fromTimestamp($this->agentBackgroundJobsService->now->getTimestamp() + 60))
            );
            self::fail('the start must fail with the lost claim');
        } catch (AgentRunClaimLostException) {
        }
        self::assertSame([], $this->agentBackgroundJobsService->rows);
        self::assertSame([], $this->agentBackgroundJobsService->dispatchedCheckMessages);
    }

    public function testAStartIntoADeletedRootIsRefused(): void
    {
        $this->agentBackgroundJobsService->conversationRows[self::ROOT_ID]['deletedAt'] = '2026-12-01 10:00:00';

        try {
            $this->agentBackgroundJobsService->startJob(
                $this->buildProvenance(),
                AgentBackgroundJobStart::create($this->recordingBackgroundJobProvider->kind, 'r', 'l', DateTime::fromTimestamp($this->agentBackgroundJobsService->now->getTimestamp() + 60))
            );
            self::fail('the start must be refused');
        } catch (AgentBackgroundJobRefusedException $refusal) {
            self::assertSame(AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION, $refusal->agentBackgroundJobAdmission->refusalReason);
        }
        self::assertSame([], $this->agentBackgroundJobsService->rows);
    }

    public function testTheAgentStopsARunningJobAndItsWorkIsCancelledWithoutANotification(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);

        $stoppedJob = $this->agentBackgroundJobsService->stopJobByAgent($this->buildRootConversation(), (int)$agentBackgroundJob->id);

        self::assertNotNull($stoppedJob);
        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $row->state);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_AGENT_STOP, $row->reportKind);
        self::assertSame(
            ['state' => AgentBackgroundJob::STATE_CANCELLED, 'reportKind' => AgentBackgroundJob::REPORT_KIND_AGENT_STOP],
            $this->recordingBackgroundJobProvider->cancelledJobStates[(int)$agentBackgroundJob->id]
        );
        self::assertSame([], $this->agentBackgroundJobsService->recordingNotificationsService->notifications);
        self::assertNull($this->agentBackgroundJobsService->stopJobByAgent($this->buildRootConversation(), (int)$agentBackgroundJob->id), 'a reported job is not stopped twice');
    }

    public function testAnAgentStopOfAnEndedJobLeavesItsEndAndItsReportAlone(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);
        $readByTheStop = $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
        // the deadline pass (or the provider's own end) ends the job between the stop's read and its statement
        $this->agentBackgroundJobsService->claimEndOfJob($agentBackgroundJob, AgentBackgroundJob::STATE_SUCCEEDED);

        $stoppedJob = $this->agentBackgroundJobsService->stopJobByAgent($this->buildRootConversation(), (int)$readByTheStop->id);

        self::assertNotNull($stoppedJob);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $stoppedJob->state, 'the stored end, not CANCELLED');
        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertNull($row->reportedAt, 'not stamped: its outcome and its notification follow');
        self::assertSame([], $this->recordingBackgroundJobProvider->cancelledJobStates, 'the stop made no transition: no cancel');
        self::assertStringContainsString(
            'has already ended (succeeded); nothing was stopped. Its notification with the result follows.',
            \DDD\Domain\AI\Entities\Conversations\Agent\Tools\StopBackgroundJobTool::answerStopped($stoppedJob, $this->agentBackgroundJobsService->now)->text
        );
        // an ended job read as such before the stop: the same
        self::assertNull($this->agentBackgroundJobsService->stopJobByAgent($this->buildRootConversation(), 4242));
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $this->agentBackgroundJobsService->stopJobByAgent($this->buildRootConversation(), (int)$agentBackgroundJob->id)?->state);
        self::assertNull($this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->reportedAt);
    }

    public function testASecondCollectorNeverReplacesAStoredOutcome(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);
        $this->agentBackgroundJobsService->claimEndOfJob($agentBackgroundJob, AgentBackgroundJob::STATE_SUCCEEDED);
        $readByTheReaper = $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
        $this->agentBackgroundJobsService->collectAndStoreOutcomeOfEndedJob($agentBackgroundJob, AgentBackgroundJobOutcome::create('42 rows imported'));

        $outcomeOfTheReaper = $this->agentBackgroundJobsService->collectAndStoreOutcomeOfEndedJob($readByTheReaper, AgentBackgroundJobOutcome::create('The result could not be collected: timeout'));

        self::assertSame('42 rows imported', $outcomeOfTheReaper->text);
        self::assertSame('42 rows imported', $readByTheReaper->outcome->text, 'the loser reports the stored outcome');
        self::assertSame('42 rows imported', $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->outcome->text);
    }

    public function testTheAgentCannotStopAJobOfAnotherConversation(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, 99);

        self::assertNull($this->agentBackgroundJobsService->stopJobByAgent($this->buildRootConversation(), (int)$agentBackgroundJob->id));
        self::assertNull($this->agentBackgroundJobsService->stopJobByAgent($this->buildRootConversation(), 4242));
        self::assertSame(AgentBackgroundJob::STATE_RUNNING, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->state);
    }

    public function testTheOwnersStopCancelsAndReportsWithoutWaking(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);

        self::assertTrue($this->agentBackgroundJobsService->stopJobByOwner($this->buildRootConversation(), $agentBackgroundJob));

        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $row->state);
        self::assertSame(AgentBackgroundJob::DELIVERY_WITHOUT_RESUME, $row->delivery);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_OWNER_STOP, $row->reportKind);
        self::assertSame(
            ['state' => AgentBackgroundJob::STATE_CANCELLED, 'reportKind' => AgentBackgroundJob::REPORT_KIND_OWNER_STOP],
            $this->recordingBackgroundJobProvider->cancelledJobStates[(int)$agentBackgroundJob->id]
        );
        self::assertTrue($this->agentBackgroundJobsService->recordingNotificationsService->notifications[0]['stamped']);
        self::assertFalse($this->agentBackgroundJobsService->stopJobByOwner($this->buildRootConversation(), $agentBackgroundJob), 'the second stop finds the job ended');
    }

    public function testAStoppedConversationStampsItsUnreportedJobsAndReturnsTheRunningOnes(): void
    {
        $runningJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);
        $endingJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);
        $this->agentBackgroundJobsService->claimEndOfJob($endingJob, AgentBackgroundJob::STATE_SUCCEEDED);
        $otherRootJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, 99);
        $stoppedAt = $this->agentBackgroundJobsService->createNow();

        $runningJobs = $this->agentBackgroundJobsService->stampJobsOfStoppedConversationEndedAndReported($this->buildRootConversation(), $stoppedAt, AgentBackgroundJob::REPORT_KIND_TURN_STOP);

        self::assertCount(1, $runningJobs->getElements());
        self::assertSame((int)$runningJob->id, (int)$runningJobs->first()->id);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $this->agentBackgroundJobsService->row((int)$runningJob->id)->state);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $this->agentBackgroundJobsService->row((int)$endingJob->id)->state, 'an ended job keeps its state');
        self::assertSame(AgentBackgroundJob::REPORT_KIND_TURN_STOP, $this->agentBackgroundJobsService->row((int)$endingJob->id)->reportKind);
        self::assertNull($this->agentBackgroundJobsService->row((int)$otherRootJob->id)->reportedAt);
        self::assertFalse($this->agentBackgroundJobsService->recordingNotificationsService->notifyRootOfJobEnd($endingJob), 'the report of the ending job loses against the stamp');

        $this->agentBackgroundJobsService->cancelWorkOfJobsAfterCommit($runningJobs);
        self::assertSame(['cancel:' . $runningJob->id], $this->recordingBackgroundJobProvider->calls);
        self::assertSame(
            ['state' => AgentBackgroundJob::STATE_CANCELLED, 'reportKind' => AgentBackgroundJob::REPORT_KIND_TURN_STOP],
            $this->recordingBackgroundJobProvider->cancelledJobStates[(int)$runningJob->id],
            'the cancel sees the job as it was stamped'
        );
    }

    public function testACancelThatFailsIsLoggedAndTheOthersGoOn(): void
    {
        $this->recordingBackgroundJobProvider->cancelFailure = 'session gone';
        $firstJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);
        $secondJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);
        $runningJobs = $this->agentBackgroundJobsService->stampJobsOfStoppedConversationEndedAndReported($this->buildRootConversation(), $this->agentBackgroundJobsService->createNow(), AgentBackgroundJob::REPORT_KIND_RUN_CANCEL);

        $this->agentBackgroundJobsService->cancelWorkOfJobsAfterCommit($runningJobs);

        self::assertSame(['cancel:' . $firstJob->id, 'cancel:' . $secondJob->id], $this->recordingBackgroundJobProvider->calls);
        self::assertCount(2, $this->agentBackgroundJobsService->loggedFailures);
    }

    public function testTheStateNoteNamesTheUnreportedJobs(): void
    {
        $now = $this->agentBackgroundJobsService->createNow();
        self::assertNull(AgentBackgroundJobsServiceWithInMemoryRows::buildRunningJobsNoteText(\DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs::newInstance(), $now));
        $buildJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);
        $buildJob->label = 'npm run build';
        $buildJob->startedAt = DateTime::fromTimestamp($now->getTimestamp() - 95);
        $this->agentBackgroundJobsService->storeRow($buildJob);
        $wakeUp = $this->agentBackgroundJobsService->storeRunningJob('timer', self::ROOT_ID);
        $wakeUp->label = 'wake-up: check the import';
        $wakeUp->dueAt = DateTime::fromTimestamp($now->getTimestamp() + 240);
        $this->agentBackgroundJobsService->storeRow($wakeUp);

        $rootConversation = $this->buildRootConversation();
        // the memo of the job history (otherwise one read through the container's service)
        $rootConversation->noteBackgroundJobStarted();
        self::assertSame(
            'Running in the background: #' . $buildJob->id . ' «npm run build» (95 s), #' . $wakeUp->id . ' «wake-up: check the import» (rings in 240 s). '
            . 'Their results are NOT available yet; each end arrives as a notification. Never report one as finished before its notification.',
            $this->agentBackgroundJobsService->buildRunningJobsNote($rootConversation, $now)
        );
    }

    protected static function assertRefused(string $refusalReason, AgentBackgroundJobAdmission $agentBackgroundJobAdmission): void
    {
        self::assertFalse($agentBackgroundJobAdmission->isAdmitted);
        self::assertSame($refusalReason, $agentBackgroundJobAdmission->refusalReason);
        self::assertNotSame('', (string)$agentBackgroundJobAdmission->refusalText);
    }

    protected function buildProvenance(int $conversationId = self::ROOT_ID, ?int $scheduleId = null, ?AIConversation $conversation = null): AgentToolCallProvenance
    {
        $agentToolCallProvenance = new AgentToolCallProvenance(
            conversationId: $conversationId,
            rootConversationId: self::ROOT_ID,
            scheduleId: $scheduleId,
            toolName: 'runShell',
            conversation: $conversation
        );
        $agentToolCallProvenance->toolCallId = 'call-1';
        $agentToolCallProvenance->conversationOwnerAccountId = 7;
        return $agentToolCallProvenance;
    }

    protected function buildRootConversation(): AIConversation
    {
        $rootConversation = AIConversation::newInstance();
        $rootConversation->id = self::ROOT_ID;
        $rootConversation->rootConversationId = null;
        return $rootConversation;
    }

    /** A job of the root that ended and was reported (it still counts towards the cap of a scheduled run). */
    protected function storeReportedJob(string $kind): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($kind, self::ROOT_ID);
        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        $row->state = AgentBackgroundJob::STATE_SUCCEEDED;
        $row->endedAt = $this->agentBackgroundJobsService->createNow();
        $row->nextCheckAt = null;
        $row->reportedAt = $this->agentBackgroundJobsService->createNow();
        $row->reportKind = AgentBackgroundJob::REPORT_KIND_NOTIFICATION;
    }

    protected function storeReportedJobsUpToTheCapOfAScheduledRun(string $kind): void
    {
        for ($jobNumber = 0; $jobNumber < $this->agentBackgroundJobsService->getScheduledRunMaxJobsPerRun(); $jobNumber++) {
            $this->storeReportedJob($kind);
        }
    }
}
