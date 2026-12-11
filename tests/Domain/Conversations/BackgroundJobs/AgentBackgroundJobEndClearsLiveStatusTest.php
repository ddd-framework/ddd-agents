<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobReading;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceBackgroundJob;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithInMemoryRows;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\RecordingBackgroundJobProvider;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Every way to an end state leaves no live status behind, on the stored row and on the job the caller holds: the end a
 * check reads (SUCCEEDED, FAILED), a job no provider knows (LOST), the deadline (TIMED_OUT, by the check and by the
 * reaper), the agent's and the owner's stop (CANCELLED) and the stamp of a stopped conversation. A job read with an end
 * state and a stale reading (a row stored before every end cleared it) is shown without it.
 */
class AgentBackgroundJobEndClearsLiveStatusTest extends UnitTestCase
{
    public const int ROOT_ID = 10;

    protected RecordingBackgroundJobProvider $recordingBackgroundJobProvider;

    protected AgentBackgroundJobsServiceWithInMemoryRows $agentBackgroundJobsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->recordingBackgroundJobProvider = new RecordingBackgroundJobProvider();
        $this->agentBackgroundJobsService = new AgentBackgroundJobsServiceWithInMemoryRows($this->recordingBackgroundJobProvider);
        $this->agentBackgroundJobsService->conversationRows[self::ROOT_ID] = ['deletedAt' => null, 'accountId' => 7, 'agentSpaceId' => 3];
    }

    public function testAnEndTheCheckReadsClearsTheLiveStatus(): void
    {
        foreach ([AgentBackgroundJob::STATE_SUCCEEDED, AgentBackgroundJob::STATE_FAILED] as $endState) {
            $agentBackgroundJob = $this->storeJobWithRunningReading();
            $this->recordingBackgroundJobProvider->readings = [AgentBackgroundJobReading::ended($endState)];
            $this->agentBackgroundJobsService->advanceSeconds(5);

            $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt));

            $this->assertEndedWithoutLiveStatus($agentBackgroundJob, $endState);
        }
    }

    public function testAJobNoProviderKnowsEndsLostWithoutLiveStatus(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob('module.not.installed');
        $agentBackgroundJob->liveStatus = AgentBackgroundJob::LIVE_STATUS_RUNNING;
        $this->agentBackgroundJobsService->storeRow($agentBackgroundJob);

        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt));

        $this->assertEndedWithoutLiveStatus($agentBackgroundJob, AgentBackgroundJob::STATE_LOST);
    }

    public function testTheDeadlineEndOfTheCheckAndOfTheReaperClearsTheLiveStatus(): void
    {
        $checkedJob = $this->storeJobWithRunningReading();
        $this->agentBackgroundJobsService->advanceSeconds(601);
        $this->agentBackgroundJobsService->checkJob($checkedJob, $this->agentBackgroundJobsService->formatMoment($checkedJob->nextCheckAt));
        $this->assertEndedWithoutLiveStatus($checkedJob, AgentBackgroundJob::STATE_TIMED_OUT);

        $selfReportingProvider = new RecordingBackgroundJobProvider('test.self-reporting', false);
        $agentBackgroundJobsService = new AgentBackgroundJobsServiceWithInMemoryRows($selfReportingProvider);
        $selfReportingJob = $agentBackgroundJobsService->storeRunningJob($selfReportingProvider->kind);
        $selfReportingJob->nextCheckAt = null;
        $selfReportingJob->liveStatus = AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST;
        $agentBackgroundJobsService->storeRow($selfReportingJob);
        $agentBackgroundJobsService->advanceSeconds(601);

        self::assertSame(1, $agentBackgroundJobsService->endJobsPastDeadline());

        $row = $agentBackgroundJobsService->row((int)$selfReportingJob->id);
        self::assertSame(AgentBackgroundJob::STATE_TIMED_OUT, $row->state);
        self::assertNull($row->liveStatus);
    }

    public function testTheAgentsStopClearsTheLiveStatus(): void
    {
        $agentBackgroundJob = $this->storeJobWithRunningReading();

        $stoppedJob = $this->agentBackgroundJobsService->stopJobByAgent($this->buildRootConversation(), (int)$agentBackgroundJob->id);

        self::assertNotNull($stoppedJob);
        self::assertNull($stoppedJob->liveStatus);
        self::assertNull($this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->liveStatus);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->state);
    }

    public function testTheOwnersStopClearsTheLiveStatus(): void
    {
        $agentBackgroundJob = $this->storeJobWithRunningReading();

        self::assertTrue($this->agentBackgroundJobsService->stopJobByOwner($this->buildRootConversation(), $agentBackgroundJob));

        $this->assertEndedWithoutLiveStatus($agentBackgroundJob, AgentBackgroundJob::STATE_CANCELLED);
    }

    public function testTheStampOfAStoppedConversationClearsTheLiveStatus(): void
    {
        $agentBackgroundJob = $this->storeJobWithRunningReading();

        $this->agentBackgroundJobsService->stampJobsOfStoppedConversationEndedAndReported(
            $this->buildRootConversation(),
            $this->agentBackgroundJobsService->createNow(),
            AgentBackgroundJob::REPORT_KIND_TURN_STOP
        );

        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $row->state);
        self::assertNull($row->liveStatus);
    }

    public function testALegacyEndedJobWithAStaleReadingIsShownWithoutIt(): void
    {
        $legacyJob = AgentBackgroundJob::newInstance();
        $legacyJob->id = 99;
        $legacyJob->kind = 'sandbox.exec';
        $legacyJob->state = AgentBackgroundJob::STATE_SUCCEEDED;
        $legacyJob->liveStatus = AgentBackgroundJob::LIVE_STATUS_RUNNING;

        self::assertNull(AgentTraceBackgroundJob::fromBackgroundJob($legacyJob)->liveStatus, 'the trace shows the end state, not the stale reading');

        $legacyJob->clearLiveStatusWhenEnded();
        self::assertNull($legacyJob->liveStatus);

        $runningJob = AgentBackgroundJob::newInstance();
        $runningJob->state = AgentBackgroundJob::STATE_RUNNING;
        $runningJob->liveStatus = AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST;
        $runningJob->clearLiveStatusWhenEnded();
        self::assertSame(AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST, $runningJob->liveStatus, 'a running job keeps its reading');
        self::assertSame(AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST, AgentTraceBackgroundJob::fromBackgroundJob($runningJob)->liveStatus);
    }

    public function testAnEndedJobReadWithoutItsLiveStatusInTheSelectGetsNoneFilledIn(): void
    {
        $narrowlySelectedJob = AgentBackgroundJob::newInstance();
        $narrowlySelectedJob->id = 98;
        $narrowlySelectedJob->state = AgentBackgroundJob::STATE_SUCCEEDED;
        unset($narrowlySelectedJob->liveStatus);

        $narrowlySelectedJob->clearLiveStatusWhenEnded();

        self::assertFalse(
            (new \ReflectionProperty(AgentBackgroundJob::class, 'liveStatus'))->isInitialized($narrowlySelectedJob),
            'a select without liveStatus stays without it (postProcessAfterMapping only clears a loaded value)'
        );
    }

    /** A running job of the root after one check that read it running: its row carries `liveStatus = RUNNING`. */
    protected function storeJobWithRunningReading(): AgentBackgroundJob
    {
        $this->recordingBackgroundJobProvider->readings = [AgentBackgroundJobReading::running('working')];
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, self::ROOT_ID);
        $this->agentBackgroundJobsService->checkJob($agentBackgroundJob, $this->agentBackgroundJobsService->formatMoment($agentBackgroundJob->nextCheckAt));
        self::assertSame(AgentBackgroundJob::LIVE_STATUS_RUNNING, $agentBackgroundJob->liveStatus);
        self::assertSame(AgentBackgroundJob::LIVE_STATUS_RUNNING, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->liveStatus);
        return $agentBackgroundJob;
    }

    protected function assertEndedWithoutLiveStatus(AgentBackgroundJob $agentBackgroundJob, string $endState): void
    {
        $row = $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id);
        self::assertSame($endState, $row->state);
        self::assertNull($row->liveStatus, 'the stored row');
        self::assertNull($agentBackgroundJob->liveStatus, 'the job the caller holds');
    }

    protected function buildRootConversation(): AIConversation
    {
        $rootConversation = AIConversation::newInstance();
        $rootConversation->id = self::ROOT_ID;
        return $rootConversation;
    }
}
