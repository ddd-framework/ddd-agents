<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobReading;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithInMemoryRows;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\RecordingBackgroundJobProvider;
use DDD\Tests\Agents\Support\UnitTestCase;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\InternalErrorException;

/**
 * {@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService::checkJob()} with a recording
 * provider over rows in memory: a job that runs, waits for the host, ends, passes its deadline, has no provider, an
 * outrun chain and a check that runs before its moment; then the end claim, the reschedule after a failure and the
 * reaper's redispatch.
 */
class AgentBackgroundJobsServiceCheckJobTest extends UnitTestCase
{
    protected RecordingBackgroundJobProvider $recordingBackgroundJobProvider;

    protected AgentBackgroundJobsServiceWithInMemoryRows $agentBackgroundJobsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->recordingBackgroundJobProvider = new RecordingBackgroundJobProvider();
        $this->agentBackgroundJobsService = new AgentBackgroundJobsServiceWithInMemoryRows($this->recordingBackgroundJobProvider);
    }

    public function testARunningJobStoresItsReadingAndSchedulesTheNextCheckInTheSecondStep(): void
    {
        $this->recordingBackgroundJobProvider->readings = [AgentBackgroundJobReading::running('compiling 240/1100')];
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $expectedNextCheckAt = $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt);

        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $expectedNextCheckAt);

        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::STATE_RUNNING, $row->state);
        self::assertSame(1, $row->checkCount);
        self::assertSame(AgentBackgroundJob::LIVE_STATUS_RUNNING, $row->liveStatus);
        self::assertSame('compiling 240/1100', $row->liveNote);
        self::assertSame($this->agentBackgroundJobsService->now->getTimestamp() + 5, $row->nextCheckAt->getTimestamp());
        self::assertCount(1, $this->agentBackgroundJobsService->dispatchedCheckMessages);
        self::assertSame(5, $this->agentBackgroundJobsService->dispatchedCheckMessages[0]['delaySeconds']);
        self::assertSame($this->agentBackgroundJobsService->formatMoment($row->nextCheckAt), $this->agentBackgroundJobsService->dispatchedCheckMessages[0]['nextCheckAt']);
        self::assertSame([7], $this->agentBackgroundJobsService->actedAsAccountIds, 'the check acts as the account of the job');
    }

    public function testTheChecksStepUpToThirtySecondsAndStayThere(): void
    {
        $this->recordingBackgroundJobProvider->readings = [AgentBackgroundJobReading::running()];
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $delays = [];
        for ($checkNumber = 0; $checkNumber < 5; $checkNumber++) {
            $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt));
            $lastMessage = $this->agentBackgroundJobsService->dispatchedCheckMessages[array_key_last($this->agentBackgroundJobsService->dispatchedCheckMessages)];
            $delays[] = $lastMessage['delaySeconds'];
            $this->agentBackgroundJobsService->advanceSeconds($lastMessage['delaySeconds']);
            $agentBackgroundJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
        }
        self::assertSame([5, 10, 30, 30, 30], $delays);
    }

    public function testAJobWaitingForTheHostIsCheckedAgainInTheShortestStep(): void
    {
        $this->recordingBackgroundJobProvider->readings = [AgentBackgroundJobReading::waitingForHost('drive commit refused while detached')];
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);

        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt));

        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST, $row->liveStatus);
        self::assertSame('drive commit refused while detached', $row->liveNote);
        self::assertSame(2, $this->agentBackgroundJobsService->dispatchedCheckMessages[0]['delaySeconds']);
    }

    public function testAnEndedJobIsEndedWithItsOutcomeAndReportedOnce(): void
    {
        $this->recordingBackgroundJobProvider->readings = [AgentBackgroundJobReading::ended(AgentBackgroundJob::STATE_SUCCEEDED)];
        $this->recordingBackgroundJobProvider->outcome = AgentBackgroundJobOutcome::create('build ok', null, 0, 252.0);
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);

        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt));

        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $row->state);
        self::assertNotNull($row->endedAt);
        self::assertNull($row->nextCheckAt);
        self::assertSame('build ok', $row->outcome->text);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_NOTIFICATION, $row->reportKind);
        self::assertSame([], $this->agentBackgroundJobsService->dispatchedCheckMessages, 'no further check after the end');
        self::assertCount(1, $this->agentBackgroundJobsService->recordingNotificationsService->notifications);
        self::assertTrue($this->agentBackgroundJobsService->recordingNotificationsService->notifications[0]['hasOutcome'], 'the outcome is stored before the report');
    }

    public function testAJobPastItsDeadlineIsCancelledAndEndsTimedOut(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $expectedNextCheckAt = $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt);
        $this->agentBackgroundJobsService->advanceSeconds(601);

        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $expectedNextCheckAt);

        self::assertSame(AgentBackgroundJob::STATE_TIMED_OUT, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->state);
        self::assertSame(
            ['readState:' . $agentBackgroundJob->id, 'cancel:' . $agentBackgroundJob->id, 'collectOutcome:' . $agentBackgroundJob->id],
            $this->recordingBackgroundJobProvider->calls,
            'read once (it still runs), then cancelled, then collected'
        );
        self::assertSame(AgentBackgroundJob::STATE_TIMED_OUT, $this->recordingBackgroundJobProvider->cancelledJobStates[(int)$agentBackgroundJob->id]['state'], 'the cancel sees the job as it ended');
        self::assertCount(1, $this->agentBackgroundJobsService->recordingNotificationsService->notifications);
    }

    public function testAnEndTheProviderReadsCountsBeforeTheDeadline(): void
    {
        // a wake-up whose check ran late (the check worker stood during a deploy): it rang, it did not time out
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $expectedNextCheckAt = $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt);
        $this->recordingBackgroundJobProvider->readings = [AgentBackgroundJobReading::ended(AgentBackgroundJob::STATE_SUCCEEDED, 'rang')];
        $this->agentBackgroundJobsService->advanceSeconds(601);

        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $expectedNextCheckAt);

        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->state);
        self::assertSame([], $this->recordingBackgroundJobProvider->cancelledJobStates, 'nothing to cancel');
        self::assertCount(1, $this->agentBackgroundJobsService->recordingNotificationsService->notifications);

        // the reaper's deadline pass reads first too (a call whose outcome is stored)
        $selfReportingProvider = new RecordingBackgroundJobProvider('test.self-reporting', false);
        $agentBackgroundJobsService = new AgentBackgroundJobsServiceWithInMemoryRows($selfReportingProvider);
        $selfReportingJob = $agentBackgroundJobsService->storeRunningJob($selfReportingProvider->kind);
        $selfReportingJob->nextCheckAt = null;
        $agentBackgroundJobsService->storeRow($selfReportingJob);
        $selfReportingProvider->readings = [AgentBackgroundJobReading::ended(AgentBackgroundJob::STATE_FAILED)];
        $agentBackgroundJobsService->advanceSeconds(601);
        self::assertSame(1, $agentBackgroundJobsService->endJobsPastDeadline());
        self::assertSame(AgentBackgroundJob::STATE_FAILED, $agentBackgroundJobsService->row((int)$selfReportingJob->id)->state);
    }

    public function testAJobWhoseKindNoProviderKnowsEndsLost(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob('module.not.installed');

        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt));

        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::STATE_LOST, $row->state);
        self::assertStringContainsString('module.not.installed', (string)$row->liveNote);
        self::assertStringContainsString('module.not.installed', (string)$row->outcome->text);
    }

    public function testAnOutrunChainEndsWithoutEffect(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $staleExpectedNextCheckAt = $this->agentBackgroundJobsService->formatMoment(DateTime::fromTimestamp($agentBackgroundJob->nextCheckAt->getTimestamp() - 10));

        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $staleExpectedNextCheckAt);

        self::assertSame(0, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->checkCount);
        self::assertSame([], $this->recordingBackgroundJobProvider->calls);
        self::assertSame([], $this->agentBackgroundJobsService->dispatchedCheckMessages);
    }

    public function testACheckBeforeItsMomentDoesNothing(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $agentBackgroundJob->nextCheckAt = DateTime::fromTimestamp($this->agentBackgroundJobsService->now->getTimestamp() + 2);
        $this->agentBackgroundJobsService->storeRow($agentBackgroundJob);

        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt));

        self::assertSame(0, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->checkCount);
        self::assertSame([], $this->recordingBackgroundJobProvider->calls);
    }

    public function testACheckOfAnEndedJobDoesNothing(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $expectedNextCheckAt = $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt);
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_CANCELLED;

        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $expectedNextCheckAt);

        self::assertSame([], $this->recordingBackgroundJobProvider->calls);
    }

    public function testTheSecondEndOfAJobLosesAndDoesNothing(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $secondHolderOfTheJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);

        self::assertTrue($this->agentBackgroundJobsService->endJob($agentBackgroundJob, AgentBackgroundJob::STATE_SUCCEEDED));
        self::assertFalse($this->agentBackgroundJobsService->endJob($secondHolderOfTheJob, AgentBackgroundJob::STATE_FAILED));

        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->state);
        self::assertCount(1, $this->agentBackgroundJobsService->recordingNotificationsService->notifications);
    }

    public function testAProviderThatFailsToCollectGivesAnOutcomeThatSaysSo(): void
    {
        $this->recordingBackgroundJobProvider->collectOutcomeFailure = 'workspace gone';
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);

        $this->agentBackgroundJobsService->endJob($agentBackgroundJob, AgentBackgroundJob::STATE_FAILED);

        self::assertSame('The result could not be collected: workspace gone', $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->outcome->text);
        self::assertCount(1, $this->agentBackgroundJobsService->loggedFailures);
    }

    public function testAnEndStateThatIsNoEndStateIsRefused(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);

        $this->expectException(InternalErrorException::class);
        $this->agentBackgroundJobsService->endJob($agentBackgroundJob, AgentBackgroundJob::STATE_RUNNING);
    }

    public function testTheRescheduleAfterAFailedCheckMovesTheChainToTheLongestStep(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $expectedNextCheckAt = $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt);

        self::assertTrue($this->agentBackgroundJobsService->rescheduleCheckAfterFailure($agentBackgroundJob, $expectedNextCheckAt));
        self::assertSame(30, $this->agentBackgroundJobsService->dispatchedCheckMessages[0]['delaySeconds']);
        self::assertFalse($this->agentBackgroundJobsService->rescheduleCheckAfterFailure($agentBackgroundJob, $expectedNextCheckAt), 'the chain moved on: no second reschedule');
    }

    public function testTheReaperRedispatchesAnOverdueCheckOnceWithoutDelay(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $this->agentBackgroundJobsService->advanceSeconds(61);

        self::assertSame(1, $this->agentBackgroundJobsService->redispatchOverdueChecks());
        self::assertSame(0, $this->agentBackgroundJobsService->redispatchOverdueChecks(), 'the check is due now, no longer overdue');

        $dispatchedCheckMessage = $this->agentBackgroundJobsService->dispatchedCheckMessages[0];
        self::assertSame(0, $dispatchedCheckMessage['delaySeconds']);
        self::assertSame($this->agentBackgroundJobsService->formatMoment($this->agentBackgroundJobsService->now), $dispatchedCheckMessage['nextCheckAt']);
        $this->agentBackgroundJobsService->checkJob($this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id), $dispatchedCheckMessage['nextCheckAt']);
        self::assertSame(1, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->checkCount, 'the redispatched message checks the job');
    }

    public function testAnOverdueCheckWithinTheGraceIsLeftAlone(): void
    {
        $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $this->agentBackgroundJobsService->advanceSeconds(59);

        self::assertSame(0, $this->agentBackgroundJobsService->redispatchOverdueChecks());
    }

    public function testTheReaperEndsAJobOfAProviderThatReportsItselfPastItsDeadline(): void
    {
        $selfReportingProvider = new RecordingBackgroundJobProvider('test.self-reporting', false);
        $agentBackgroundJobsService = new AgentBackgroundJobsServiceWithInMemoryRows($selfReportingProvider);
        $agentBackgroundJob = $agentBackgroundJobsService->storeRunningJob($selfReportingProvider->kind);
        $agentBackgroundJob->nextCheckAt = null;
        $agentBackgroundJobsService->storeRow($agentBackgroundJob);
        $agentBackgroundJobsService->advanceSeconds(600);
        self::assertSame(0, $agentBackgroundJobsService->endJobsPastDeadline(), 'not past the deadline yet');

        $agentBackgroundJobsService->advanceSeconds(1);

        self::assertSame(1, $agentBackgroundJobsService->endJobsPastDeadline());
        self::assertSame(AgentBackgroundJob::STATE_TIMED_OUT, $agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->state);
        self::assertSame(AgentBackgroundJob::STATE_TIMED_OUT, $selfReportingProvider->cancelledJobStates[(int)$agentBackgroundJob->id]['state']);
    }

    public function testTheReaperEndsAJobWhoseKindNoProviderKnowsLostAtItsDeadline(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob('module.not.installed');
        $agentBackgroundJob->nextCheckAt = null;
        $this->agentBackgroundJobsService->storeRow($agentBackgroundJob);
        $this->agentBackgroundJobsService->advanceSeconds(601);

        self::assertSame(1, $this->agentBackgroundJobsService->endJobsPastDeadline());

        self::assertSame(AgentBackgroundJob::STATE_LOST, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->state);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_NOTIFICATION, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->reportKind);
    }

    public function testTheReaperRedispatchesTheCheckOfAJobWhoseKindNoProviderKnowsAndTheCheckEndsItLost(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob('module.not.installed');
        $this->agentBackgroundJobsService->advanceSeconds(61);
        self::assertSame(1, $this->agentBackgroundJobsService->redispatchOverdueChecks());

        $this->agentBackgroundJobsService->checkJob(
            $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id),
            $this->agentBackgroundJobsService->dispatchedCheckMessages[0]['nextCheckAt']
        );

        self::assertSame(AgentBackgroundJob::STATE_LOST, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->state);
    }

    public function testAJobOfAReferenceIsFoundWhateverItsState(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $this->agentBackgroundJobsService->endJob($agentBackgroundJob, AgentBackgroundJob::STATE_SUCCEEDED);

        self::assertTrue($this->agentBackgroundJobsService->hasJobOfReference($this->recordingBackgroundJobProvider->kind, (string)$agentBackgroundJob->reference));
        self::assertFalse($this->agentBackgroundJobsService->hasJobOfReference($this->recordingBackgroundJobProvider->kind, 'never-started'));
        self::assertFalse($this->agentBackgroundJobsService->hasJobOfReference('other.kind', (string)$agentBackgroundJob->reference));
    }

    public function testTheLargestStepNotBeyondNextCheckNotBeforeIsChosen(): void
    {
        $now = DateTime::fromTimestamp(1_800_000_000);
        $service = AgentBackgroundJobsServiceWithInMemoryRows::class;
        self::assertSame(30, $service::chooseNextCheckDelaySeconds(1, $this->buildReadingDueIn($now, 240), $now));
        self::assertSame(5, $service::chooseNextCheckDelaySeconds(1, $this->buildReadingDueIn($now, 7), $now));
        self::assertSame(10, $service::chooseNextCheckDelaySeconds(3, $this->buildReadingDueIn($now, 12), $now));
        self::assertSame(2, $service::chooseNextCheckDelaySeconds(3, $this->buildReadingDueIn($now, 1), $now), 'at least the shortest step');
        self::assertSame(2, $service::chooseNextCheckDelaySeconds(3, $this->buildReadingDueIn($now, -5), $now));
        self::assertSame(2, $service::chooseNextCheckDelaySeconds(0, AgentBackgroundJobReading::running(), $now));
        self::assertSame(30, $service::chooseNextCheckDelaySeconds(9, AgentBackgroundJobReading::running(), $now));
        self::assertSame(2, $service::chooseNextCheckDelaySeconds(9, AgentBackgroundJobReading::waitingForHost('x'), $now));
    }

    protected function buildReadingDueIn(DateTime $now, int $seconds): AgentBackgroundJobReading
    {
        return AgentBackgroundJobReading::running(null, DateTime::fromTimestamp($now->getTimestamp() + $seconds));
    }
}
