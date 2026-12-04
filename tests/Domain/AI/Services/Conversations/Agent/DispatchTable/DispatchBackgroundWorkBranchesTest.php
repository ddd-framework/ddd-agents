<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\DispatchTable;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\StopBackgroundJobTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WakeMeTool;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobStart;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Exceptions\Conversations\AgentBackgroundJobRefusedException;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentTimerBackgroundJobProviderService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The two background-work branches of {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallDispatchService::dispatchToolCall()}
 * with the core's job service replaced: `wake_me` (a sub-agent refused before any read, the open wake-ups and the
 * count since the owner wrote read from the core, the job started with its provenance, a refusal of the core
 * answered) and `stop_background_job` (stopped, unknown, without a number, in a sub-agent).
 */
class DispatchBackgroundWorkBranchesTest extends UnitTestCase
{
    use DispatchTableFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addNeutralToolEffectsToTheCatalog();
    }

    protected function tearDown(): void
    {
        $this->restoreTheEffectCatalog();
        parent::tearDown();
    }

    public function testAnAdmittedWakeUpStartsATimerJobThroughTheCore(): void
    {
        [$dispatchService, $jobsService] = $this->dispatchServiceWithJobs();
        $conversation = $this->rootConversation();
        $callRow = $this->appendCallRow($conversation, WakeMeTool::NAME, ['inSeconds' => 600, 'note' => 'check the import'], 'call_wake');

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $callRow->toolCall->status);
        self::assertStringStartsWith('Wake-up #41 set: you are woken in 600 s with your note.', (string)$callRow->toolCall->result);
        self::assertSame(self::NO_LOOP_FLAGS, $loopFlags);
        self::assertCount(1, $jobsService->startedJobs);
        [$agentToolCallProvenance, $agentBackgroundJobStart] = $jobsService->startedJobs[0];
        self::assertSame(AgentTimerBackgroundJobProviderService::KIND, $agentBackgroundJobStart->kind);
        self::assertSame('wake:call_wake', $agentBackgroundJobStart->reference);
        self::assertSame('call_wake', $agentToolCallProvenance->toolCallId);
        self::assertSame([], $dispatchService->executedToolNames, 'a meta tool never reaches the execution');
    }

    public function testTheOpenWakeUpsAndTheCountSinceTheOwnerWroteComeFromTheCore(): void
    {
        [$dispatchService, $jobsService] = $this->dispatchServiceWithJobs();
        foreach ([21, 22, 23] as $id) {
            $openWakeUp = $this->job($id, AgentTimerBackgroundJobProviderService::KIND, null);
            $jobsService->unreportedJobs->add($openWakeUp);
        }
        $sandboxJob = $this->job(24, 'sandbox.exec', null);
        $jobsService->unreportedJobs->add($sandboxJob);
        $conversation = $this->rootConversation();
        $callRow = $this->appendCallRow($conversation, WakeMeTool::NAME, ['inSeconds' => 600, 'note' => 'check'], 'call_wake');
        $this->dispatch($dispatchService, $conversation, $callRow);
        self::assertSame(AIConversationMessage::STATUS_FAILED, $callRow->toolCall->status);
        self::assertSame('Not set: 3 wake-ups are already open (#21, #22, #23). Wait for one or stop one with stop_background_job.', $callRow->toolCall->result, 'the sandbox job is no wake-up');
        self::assertSame([], $jobsService->startedJobs);

        [$dispatchService, $jobsService] = $this->dispatchServiceWithJobs();
        $dispatchService->newestOwnerTextMessageId = 500;
        for ($id = 1; $id <= 12; $id++) {
            $wakeUp = $this->job($id, AgentTimerBackgroundJobProviderService::KIND, $id <= 2 ? 400 + $id : 500 + $id);
            $jobsService->newestJobs->add($wakeUp);
        }
        $conversation = $this->rootConversation();
        $callRow = $this->appendCallRow($conversation, WakeMeTool::NAME, ['inSeconds' => 600, 'note' => 'check'], 'call_wake');
        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);
        self::assertStringStartsWith('Not set: you were woken 10 times since the owner last wrote.', (string)$callRow->toolCall->result);
        self::assertTrue($loopFlags['forceToolLessAnswerStep'], 'the next step tells the owner');
        self::assertSame(100, $jobsService->newestJobsLimit);
    }

    public function testAWakeUpBesideARunningJobIsRefusedOnceAndSetWhenCalledAgainWithTheSameNote(): void
    {
        [$dispatchService, $jobsService] = $this->dispatchServiceWithJobs();
        $runningJob = $this->job(30, 'sandbox.exec', 600);
        $runningJob->delivery = AgentBackgroundJob::DELIVERY_RESUME;
        $jobsService->unreportedJobs->add($runningJob);
        $conversation = $this->rootConversation();

        $firstCallRow = $this->appendCallRow($conversation, WakeMeTool::NAME, ['inSeconds' => 180, 'note' => 'check the nightly import'], 'call_wake_1');
        $this->dispatch($dispatchService, $conversation, $firstCallRow);
        self::assertSame(AIConversationMessage::STATUS_FAILED, $firstCallRow->toolCall->status);
        self::assertStringStartsWith('Not set: background job #30 «job 30» still runs', (string)$firstCallRow->toolCall->result);

        $otherNoteCallRow = $this->appendCallRow($conversation, WakeMeTool::NAME, ['inSeconds' => 180, 'note' => 'wait for the job'], 'call_wake_2');
        $this->dispatch($dispatchService, $conversation, $otherNoteCallRow);
        self::assertSame(AIConversationMessage::STATUS_FAILED, $otherNoteCallRow->toolCall->status, 'another note is refused on its own');

        $repeatedCallRow = $this->appendCallRow($conversation, WakeMeTool::NAME, ['inSeconds' => 180, 'note' => 'check the nightly import'], 'call_wake_3');
        $this->dispatch($dispatchService, $conversation, $repeatedCallRow);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $repeatedCallRow->toolCall->status);
        self::assertCount(1, $jobsService->startedJobs, 'the repeated call with the same note is set');
    }

    public function testARefusalOfTheCoreIsTheAnswerAndASubAgentIsRefusedBeforeAnyRead(): void
    {
        [$dispatchService, $jobsService] = $this->dispatchServiceWithJobs();
        $jobsService->refusal = 'this conversation already has 8 background jobs that have not reported.';
        $conversation = $this->rootConversation();
        $callRow = $this->appendCallRow($conversation, WakeMeTool::NAME, ['inSeconds' => 60, 'note' => 'check'], 'call_wake');
        $this->dispatch($dispatchService, $conversation, $callRow);
        self::assertSame(AIConversationMessage::STATUS_FAILED, $callRow->toolCall->status);
        self::assertSame('Not set: this conversation already has 8 background jobs that have not reported.', $callRow->toolCall->result);

        [$dispatchService, $jobsService] = $this->dispatchServiceWithJobs();
        $child = $this->rootConversation();
        $child->delegatedFromMessageId = 77;
        $child->rootConversationId = 70;
        $callRow = $this->appendCallRow($child, WakeMeTool::NAME, ['inSeconds' => 60, 'note' => 'check'], 'call_wake');
        $this->dispatch($dispatchService, $child, $callRow);
        self::assertStringStartsWith('Not set: a sub-agent cannot set a wake-up.', (string)$callRow->toolCall->result);
        self::assertSame([], $jobsService->calls, 'nothing was read');
    }

    public function testTheStopBranch(): void
    {
        [$dispatchService, $jobsService] = $this->dispatchServiceWithJobs();
        $stoppedJob = $this->job(12, 'sandbox.exec', null);
        $stoppedJob->label = 'npm run build';
        $stoppedJob->reportKind = AgentBackgroundJob::REPORT_KIND_AGENT_STOP;
        $jobsService->stoppableJob = $stoppedJob;
        $conversation = $this->rootConversation();

        $callRow = $this->appendCallRow($conversation, StopBackgroundJobTool::NAME, ['job' => 12], 'call_stop');
        $this->dispatch($dispatchService, $conversation, $callRow);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $callRow->toolCall->status);
        self::assertStringStartsWith('Background job #12 «npm run build» stopped after', (string)$callRow->toolCall->result);
        self::assertSame(['stopJobByAgent:12'], $jobsService->calls);

        $unknownRow = $this->appendCallRow($conversation, StopBackgroundJobTool::NAME, ['job' => 13], 'call_stop_2');
        $this->dispatch($dispatchService, $conversation, $unknownRow);
        self::assertSame(StopBackgroundJobTool::answerNoSuchJob(13)->text, $unknownRow->toolCall->result);

        $withoutNumberRow = $this->appendCallRow($conversation, StopBackgroundJobTool::NAME, [], 'call_stop_3');
        $this->dispatch($dispatchService, $conversation, $withoutNumberRow);
        self::assertSame(StopBackgroundJobTool::answerWithoutJobNumber()->text, $withoutNumberRow->toolCall->result);

        $child = $this->rootConversation();
        $child->delegatedFromMessageId = 77;
        $child->rootConversationId = 70;
        $childRow = $this->appendCallRow($child, StopBackgroundJobTool::NAME, ['job' => 12], 'call_stop_4');
        $this->dispatch($dispatchService, $child, $childRow);
        self::assertSame(StopBackgroundJobTool::answerInASubAgent()->text, $childRow->toolCall->result);
    }

    /** @return array{0: DispatchBackgroundWorkDispatchServiceDouble, 1: DispatchBackgroundJobsServiceDouble} */
    protected function dispatchServiceWithJobs(): array
    {
        /** @var DispatchBackgroundJobsServiceDouble $jobsService */
        $jobsService = self::instantiateWithoutConstructor(DispatchBackgroundJobsServiceDouble::class);
        $jobsService->unreportedJobs = AgentBackgroundJobs::newInstance();
        $jobsService->newestJobs = AgentBackgroundJobs::newInstance();
        $dispatchService = new DispatchBackgroundWorkDispatchServiceDouble();
        $dispatchService->jobsServiceDouble = $jobsService;
        return [$dispatchService, $jobsService];
    }

    protected function rootConversation(): DispatchTableConversation
    {
        $conversation = $this->conversation();
        $conversation->id = 70;
        return $conversation;
    }

    protected function job(int $id, string $kind, ?int $toolCallMessageId): AgentBackgroundJob
    {
        /** @var AgentBackgroundJob $agentBackgroundJob */
        $agentBackgroundJob = self::instantiateWithoutConstructor(AgentBackgroundJob::class);
        $agentBackgroundJob->id = $id;
        $agentBackgroundJob->kind = $kind;
        $agentBackgroundJob->label = 'job ' . $id;
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_RUNNING;
        $agentBackgroundJob->toolCallMessageId = $toolCallMessageId;
        return $agentBackgroundJob;
    }
}
