<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobReading;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobNotificationsServiceWithDoubles;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithInMemoryRows;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\RecordingBackgroundJobProvider;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The report service without a database: a gone or deleted root is stamped without a row, lost reports are collected
 * and reported (a lost owner stop as such), the turn head of a child reports nothing, the notification names the
 * sub-agent and the other waking jobs, the synchronous drive waits in the steps until the end or the deadline.
 */
class AgentBackgroundJobNotificationsServiceTest extends UnitTestCase
{
    protected RecordingBackgroundJobProvider $recordingBackgroundJobProvider;

    protected AgentBackgroundJobsServiceWithInMemoryRows $agentBackgroundJobsService;

    protected AgentBackgroundJobNotificationsServiceWithDoubles $agentBackgroundJobNotificationsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->recordingBackgroundJobProvider = new RecordingBackgroundJobProvider();
        $this->agentBackgroundJobsService = new AgentBackgroundJobsServiceWithInMemoryRows($this->recordingBackgroundJobProvider);
        $this->agentBackgroundJobNotificationsService = new AgentBackgroundJobNotificationsServiceWithDoubles($this->agentBackgroundJobsService);
    }

    public function testTheEndOfAJobOfAGoneRootIsStampedWithoutARow(): void
    {
        $this->agentBackgroundJobNotificationsService->notifyThroughTheService = true;
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $this->agentBackgroundJobsService->claimEndOfJob($agentBackgroundJob, AgentBackgroundJob::STATE_SUCCEEDED);

        self::assertFalse($this->agentBackgroundJobNotificationsService->notifyRootOfJobEnd($agentBackgroundJob));

        self::assertSame(AgentBackgroundJob::REPORT_KIND_CONVERSATION_DELETED, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->reportKind);
    }

    public function testTheEndOfAJobOfADeletedRootIsStampedWithoutARow(): void
    {
        $this->agentBackgroundJobNotificationsService->notifyThroughTheService = true;
        $deletedRoot = AIConversation::newInstance();
        $deletedRoot->id = 10;
        $deletedRoot->deletedAt = DateTime::fromTimestamp(1_799_000_000);
        $this->agentBackgroundJobNotificationsService->storedRootConversation = $deletedRoot;
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);

        self::assertFalse($this->agentBackgroundJobNotificationsService->notifyRootOfJobEnd($agentBackgroundJob));

        self::assertSame(AgentBackgroundJob::REPORT_KIND_CONVERSATION_DELETED, $this->agentBackgroundJobsService->row((int)$agentBackgroundJob->id)->reportKind);
    }

    public function testTheReaperCollectsAMissingOutcomeAndReportsLostEnds(): void
    {
        $endedJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $this->agentBackgroundJobsService->claimEndOfJob($endedJob, AgentBackgroundJob::STATE_SUCCEEDED);
        $ownerStoppedJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $this->agentBackgroundJobsService->claimEndOfJob($ownerStoppedJob, AgentBackgroundJob::STATE_CANCELLED);
        // the owner's stop names itself in its own statement; its notification got lost
        $this->agentBackgroundJobsService->rows[(int)$ownerStoppedJob->id]->reportKind = AgentBackgroundJob::REPORT_KIND_OWNER_STOP;
        $providerCancelledJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $this->agentBackgroundJobsService->claimEndOfJob($providerCancelledJob, AgentBackgroundJob::STATE_CANCELLED);
        $freshEnd = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $this->agentBackgroundJobsService->advanceSeconds(121);
        $this->agentBackgroundJobsService->claimEndOfJob($freshEnd, AgentBackgroundJob::STATE_SUCCEEDED);

        self::assertSame(3, $this->agentBackgroundJobNotificationsService->notifyUnreportedJobEnds());

        self::assertSame(
            [
                ['agentBackgroundJobId' => (int)$endedJob->id, 'reportKind' => AgentBackgroundJob::REPORT_KIND_NOTIFICATION, 'hadOutcome' => true],
                ['agentBackgroundJobId' => (int)$ownerStoppedJob->id, 'reportKind' => AgentBackgroundJob::REPORT_KIND_OWNER_STOP, 'hadOutcome' => false],
                // a CANCELLED the provider reported is no owner's stop: its outcome is collected, a normal notification
                ['agentBackgroundJobId' => (int)$providerCancelledJob->id, 'reportKind' => AgentBackgroundJob::REPORT_KIND_NOTIFICATION, 'hadOutcome' => true],
            ],
            $this->agentBackgroundJobNotificationsService->notifiedJobs
        );
        // the stopped jobs' work is cancelled again before the report (the stop's process may have died before it)
        self::assertSame(
            [(int)$ownerStoppedJob->id, (int)$providerCancelledJob->id],
            array_keys($this->recordingBackgroundJobProvider->cancelledJobStates)
        );
        self::assertNull($this->agentBackgroundJobsService->row((int)$freshEnd->id)->reportedAt, 'an end within the grace waits');
        self::assertSame(0, $this->agentBackgroundJobNotificationsService->notifyUnreportedJobEnds(), 'reported once');
    }

    public function testTheTurnHeadReportsEndsWithAnOutcomeAtOnceAndNothingForAChild(): void
    {
        $endedJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);
        $this->agentBackgroundJobsService->endJob($endedJob, AgentBackgroundJob::STATE_SUCCEEDED);
        $this->agentBackgroundJobsService->rows[(int)$endedJob->id]->reportedAt = null;
        $child = AIConversation::newInstance();
        $child->id = 11;
        $child->rootConversationId = 10;
        self::assertSame(0, $this->agentBackgroundJobNotificationsService->deliverLostNotificationsOfRoot($child));

        $root = AIConversation::newInstance();
        $root->id = 10;
        $root->rootConversationId = null;
        self::assertSame(1, $this->agentBackgroundJobNotificationsService->deliverLostNotificationsOfRoot($root));
    }

    public function testTheNotificationNamesTheSubAgentThatStartedTheJobAndTheOtherWakingJobs(): void
    {
        $subAgentRecord = new DelegationSubAgentRecord();
        $subAgentRecord->number = 3;
        $subAgentRecord->label = 'Build';
        $subAgentRecord->childConversationId = 11;
        $this->agentBackgroundJobNotificationsService->subAgentRecordsOfRoot->add($subAgentRecord);
        $endedJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, 10, 11);
        $otherWakingJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, 10);
        $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, 10, null, AgentBackgroundJob::DELIVERY_WITHOUT_RESUME);
        $this->agentBackgroundJobsService->claimEndOfJob($endedJob, AgentBackgroundJob::STATE_FAILED);
        $root = AIConversation::newInstance();
        $root->id = 10;

        $text = $this->agentBackgroundJobNotificationsService->buildNotification($root, $endedJob, $this->agentBackgroundJobsService->createNow())->text;

        self::assertStringContainsString('FAILED (ran 0 s). Started by sub-agent #3 «Build».', $text);
        self::assertStringEndsWith('Still running: background job ' . $otherWakingJob->buildNameWithoutNumber() . ' (0 s).', $text);
    }

    public function testTheSignalSourceFollowsTheDelivery(): void
    {
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->delivery = AgentBackgroundJob::DELIVERY_RESUME;
        self::assertSame(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED, AgentBackgroundJobNotificationsService::findSignalSourceOfJob($agentBackgroundJob));
        $agentBackgroundJob->delivery = AgentBackgroundJob::DELIVERY_WITHOUT_RESUME;
        self::assertSame(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_WITHOUT_RESUME, AgentBackgroundJobNotificationsService::findSignalSourceOfJob($agentBackgroundJob));
    }

    public function testTheSynchronousDriveWaitsInTheStepsUntilTheEnd(): void
    {
        $this->recordingBackgroundJobProvider->readings = [
            AgentBackgroundJobReading::running(),
            AgentBackgroundJobReading::running(),
            AgentBackgroundJobReading::running(),
            AgentBackgroundJobReading::running(),
            AgentBackgroundJobReading::ended(AgentBackgroundJob::STATE_SUCCEEDED),
        ];
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);

        $endedJob = $this->agentBackgroundJobNotificationsService->waitForEndOfJob($agentBackgroundJob);

        self::assertSame([5, 10, 30, 30], $this->agentBackgroundJobNotificationsService->pausedSeconds);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $endedJob?->state);
        self::assertFalse($endedJob->isReported(), 'the step stamps and writes the report itself');
    }

    public function testTheSynchronousDriveStopsAJobAtItsDeadline(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind);

        $endedJob = $this->agentBackgroundJobNotificationsService->waitForEndOfJob($agentBackgroundJob);

        self::assertSame(AgentBackgroundJob::STATE_TIMED_OUT, $endedJob?->state);
        self::assertSame(AgentBackgroundJob::STATE_TIMED_OUT, $this->recordingBackgroundJobProvider->cancelledJobStates[(int)$agentBackgroundJob->id]['state']);
        self::assertLessThanOrEqual(601 + 30, array_sum($this->agentBackgroundJobNotificationsService->pausedSeconds));
    }

    public function testTheSynchronousDriveFindsAJobAStopEndedMeanwhile(): void
    {
        $agentBackgroundJob = $this->agentBackgroundJobsService->storeRunningJob($this->recordingBackgroundJobProvider->kind, 10);
        $root = AIConversation::newInstance();
        $root->id = 10;
        $this->agentBackgroundJobsService->stampJobsOfStoppedConversationEndedAndReported($root, $this->agentBackgroundJobsService->createNow(), AgentBackgroundJob::REPORT_KIND_TURN_STOP);

        $endedJob = $this->agentBackgroundJobNotificationsService->waitForEndOfJob($agentBackgroundJob);

        self::assertTrue($endedJob?->isReported());
    }
}
