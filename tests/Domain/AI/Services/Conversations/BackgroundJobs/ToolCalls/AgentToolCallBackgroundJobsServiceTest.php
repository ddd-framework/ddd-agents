<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCallWriteGuard;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolExecutionTimeout;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRunsAsBackgroundJob;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinition;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Exceptions\Conversations\AgentBackgroundToolCallWritesConversationException;
use DDD\Domain\AI\Messenger\Conversations\AgentWorkerStateResetter;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobProviderService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultRecording;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The background tool call without a database: the answers of the turn (detached, the outcome taken after a lost
 * detach, stopped, duplicate) with their exact wording, the short outcomes of the notification, the result row's call,
 * the admission's refusals that keep the call in the turn, the conversation write guard of the worker, the outcome copy
 * and the provider's fixed answers.
 */
class AgentToolCallBackgroundJobsServiceTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        AgentBackgroundToolCallWriteGuard::close();
        parent::tearDown();
    }

    public function testAfterTheWindowTheCallIsAnsweredDetachedAndHoldsOnlyPlatformText(): void
    {
        $service = new InMemoryToolCallBackgroundJobsService();
        $toolCall = $this->buildToolCall();

        $toolResult = $this->wait($service, $toolCall, $this->buildJob(42), 300);

        self::assertFalse($toolResult->isError);
        self::assertSame(
            'Still running in the background as job #42 (limit 300 s). Its result is NOT available yet. Its end wakes you in this'
            . ' conversation by itself, with the result: do not wait for it and do not check on it (no status reads, no wake_me for'
            . ' it). Go on with other work, or end your reply now telling the owner in one sentence that it still runs. Never'
            . ' report it as finished. Its full result follows the notification as a tool result of this same tool.',
            $toolResult->content
        );
        self::assertFalse($toolResult->returnedUntrustedContent);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $toolCall->status);
        self::assertTrue($toolCall->isDetachedToBackgroundJob());
        self::assertTrue($toolCall->holdsOnlyPlatformText(), 'no foreign content: the screening skips the row');
        self::assertSame([], $service->turnEndStates, 'the job stays running for its notification');
    }

    public function testAnOutcomeStoredRightBeforeTheDetachIsTakenAfterAll(): void
    {
        $service = new InMemoryToolCallBackgroundJobsService();
        $service->detachSucceeds = false;
        $service->storedToolCall = $this->buildStoredRow(42, $this->buildOutcome('the text', false));
        $toolCall = $this->buildToolCall();

        $toolResult = $this->wait($service, $toolCall, $this->buildJob(42), 300);

        self::assertSame('the text', $toolResult->content);
        self::assertTrue($toolResult->returnedUntrustedContent);
        self::assertSame('the text', $toolCall->result);
        self::assertTrue($toolCall->returnedUntrustedContent, 'the screening sees the row as foreign content');
        self::assertFalse($toolCall->isDetachedToBackgroundJob());
        self::assertSame(42, $toolCall->backgroundJobId);
        self::assertSame([AgentBackgroundJob::STATE_SUCCEEDED], $service->turnEndStates);
    }

    public function testAStopInsideTheWindowEndsTheCallAsStopped(): void
    {
        $service = new InMemoryToolCallBackgroundJobsService();
        $service->windowStopStamp = '2027-01-15 08:00:00';
        $toolCall = $this->buildToolCall();

        $toolResult = $this->wait($service, $toolCall, $this->buildJob(42), 300);

        self::assertTrue($toolResult->isError);
        self::assertSame('Stopped before it finished (background job #42). What it changed before may persist; check before you retry.', $toolResult->content);
        self::assertSame(AIConversationMessage::STATUS_FAILED, $toolCall->status);
    }

    public function testTheSameCallWhileItsJobRunsIsAnsweredWithTheRunningJob(): void
    {
        $toolCall = $this->buildToolCall();

        $toolResult = self::invokeMethod(new InMemoryToolCallBackgroundJobsService(), 'answerDuplicateCall', [$toolCall, 42]);

        self::assertSame('Already running as background job #42 — its end arrives as a notification.', $toolResult->content);
        self::assertFalse($toolResult->isError);
        self::assertTrue($toolCall->holdsOnlyPlatformText());
        self::assertSame(42, $toolCall->backgroundJobId);
    }

    public function testTheShortOutcomesOfTheNotification(): void
    {
        $service = new InMemoryToolCallBackgroundJobsService();
        $job = $this->buildJob(42);

        $succeeded = $this->buildStoredRow(42, $this->buildOutcome('the text', false));
        self::assertSame('`readDocuments` finished. Its full result follows as a tool result.', $service->buildJobOutcome($job, $succeeded)->text);

        $failed = $this->buildStoredRow(42, $this->buildOutcome('Tool error: the store answered 503.', true));
        self::assertSame(
            'FAILED: Tool error: the store answered 503. What it changed before the failure may persist; check before you retry.',
            $service->buildJobOutcome($job, $failed)->text
        );

        $workerCrashed = $this->buildStoredRow(42, $this->buildOutcome('Tool error: ' . sprintf(AgentToolCallBackgroundJobsService::WORKER_CRASHED_TEXT, 'Allowed memory size of 134217728 bytes exhausted'), true));
        self::assertSame(
            'FAILED: Tool error: The worker that ran the call crashed (Allowed memory size of 134217728 bytes exhausted). What it changed before may persist; check before you retry.',
            $service->buildJobOutcome($job, $workerCrashed)->text,
            'the consequence once'
        );

        $timedOutJob = $this->buildJob(42);
        $timedOutJob->state = AgentBackgroundJob::STATE_TIMED_OUT;
        self::assertStringStartsWith('`readDocuments` was stopped at its deadline after ', $service->buildJobOutcome($timedOutJob, $this->buildStoredRow(42, null))->text);
        self::assertStringEndsWith(' s. What it changed before may persist; check before you retry.', $service->buildJobOutcome($timedOutJob, $this->buildStoredRow(42, null))->text);
    }

    public function testTheResultRowCarriesTheWholeOutcomeUnderTheJobsId(): void
    {
        $outcome = $this->buildOutcome('all 12 invoices', false);
        $outcome->arguments = ['paths' => ['/a.pdf']];

        $resultToolCall = (new InMemoryToolCallBackgroundJobsService())->buildResultToolCall($this->buildStoredRow(42, $outcome), $outcome);

        self::assertSame('bgjob-42', $resultToolCall->toolCallId);
        self::assertSame('readDocuments', $resultToolCall->name);
        self::assertSame(['paths' => ['/a.pdf']], $resultToolCall->arguments);
        self::assertSame('all 12 invoices', $resultToolCall->result);
        self::assertTrue($resultToolCall->isBackgroundJobResult);
        self::assertSame(42, $resultToolCall->backgroundJobId);
        self::assertTrue($resultToolCall->returnedUntrustedContent, 'the result row is screened');
        self::assertNull($resultToolCall->executionLease);
    }

    public function testTheCallRowOfATurnThatDiedInTheWindowIsAnsweredAsADetach(): void
    {
        $callToolCall = new ToolCall();
        $callToolCall->name = 'readDocument';
        $callToolCall->status = AIConversationMessage::STATUS_PENDING;
        self::assertTrue(AgentToolCallBackgroundJobsService::isCallRowLeftPending($callToolCall));

        AgentToolCallBackgroundJobsService::answerCallRowLeftPending($callToolCall, 118);

        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $callToolCall->status);
        self::assertSame('The turn that waited for this call stopped; the call ran on as background job #118. Its full result follows the notification as a tool result of this same tool.', $callToolCall->result);
        self::assertTrue($callToolCall->isDetachedToBackgroundJob);
        self::assertFalse($callToolCall->returnedUntrustedContent);
        self::assertSame(118, $callToolCall->backgroundJobId);
        self::assertFalse(AgentToolCallBackgroundJobsService::isCallRowLeftPending($callToolCall), 'an answered row is left alone');
    }

    public function testTheAttachedResultRowKeepsTheStatusOfItsOutcome(): void
    {
        $jobsService = new InMemoryToolCallBackgroundJobsService();
        $outcome = $this->buildOutcome('all 12 invoices', false);
        /** @var AIConversationMessage $resultMessage */
        $resultMessage = self::instantiateWithoutConstructor(AIConversationMessage::class);

        $jobsService->attachResultToolCall($resultMessage, $jobsService->buildResultToolCall($this->buildStoredRow(42, $outcome), $outcome));

        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $resultMessage->toolCall->status, 'a PENDING result row is never screened and shows as running');
        $failedOutcome = $this->buildOutcome('the drive answered 503', false);
        $failedOutcome->status = AIConversationMessage::STATUS_FAILED;
        $jobsService->attachResultToolCall($resultMessage, $jobsService->buildResultToolCall($this->buildStoredRow(43, $failedOutcome), $failedOutcome));
        self::assertSame(AIConversationMessage::STATUS_FAILED, $resultMessage->toolCall->status);
    }

    public function testTheLimitIsTheToolsOwnOrTheDefault(): void
    {
        $service = new InMemoryToolCallBackgroundJobsService();
        $toolDefinition = new ToolDefinition();
        $toolDefinition->executionTimeoutSeconds = 300;

        self::assertSame(300, $service->findLimitSeconds($toolDefinition));
        self::assertSame(MCPToolExecutionTimeout::DEFAULT_SECONDS, $service->findLimitSeconds(null));
    }

    public function testTheJobPathHasItsOwnLimitAndTheTurnKeepsTheToolsTimeout(): void
    {
        $service = new InMemoryToolCallBackgroundJobsService();
        $toolDefinition = new ToolDefinition();
        $toolDefinition->executionTimeoutSeconds = 300;
        $toolDefinition->backgroundJobLimitSeconds = 900;

        self::assertSame(900, $service->findLimitSeconds($toolDefinition), 'the job path: limitSeconds of #[MCPToolRunsAsBackgroundJob]');
        self::assertSame(300, $toolDefinition->executionTimeoutSeconds, 'the turn path keeps #[MCPToolExecutionTimeout]');
        $toolDefinition->backgroundJobLimitSeconds = 99999;
        self::assertSame(AgentBackgroundJobsService::DEFAULT_MAX_RUN_SECONDS, $service->findLimitSeconds($toolDefinition), 'capped by AI.backgroundJobs.maxRunSeconds');
    }

    public function testReadDocumentsDeclaresALongerLimitAsABackgroundJob(): void
    {
        foreach (['readDocument', 'readDocuments'] as $toolName) {
            $reflectionMethod = new \ReflectionMethod(AgentFilesMCPPackage::class, $toolName);
            self::assertSame(300, $reflectionMethod->getAttributes(MCPToolExecutionTimeout::class)[0]->newInstance()->seconds, $toolName . ': the turn keeps 300 s');
            self::assertSame(900, $reflectionMethod->getAttributes(MCPToolRunsAsBackgroundJob::class)[0]->newInstance()->limitSeconds, $toolName . ': the job runs 900 s');
        }
    }

    public function testAnEvaluationRunOrARecordedComparisonKeepsTheCallInTheTurn(): void
    {
        $service = new InMemoryToolCallBackgroundJobsService();
        $service->declaredToolDefinition = new ToolDefinition();
        $service->declaredToolDefinition->runsAsBackgroundJob = true;
        $callMessage = new AIConversationMessage();
        $callMessage->id = 11;

        $evalConversation = $this->createMock(AIConversation::class);
        $evalConversation->method('isEvalRun')->willReturn(true);
        self::assertNull($service->executeToolCallAsBackgroundJobIfAdmitted($this->buildToolCall(), $evalConversation, $callMessage));

        $recordingBefore = MCPToolExecutorService::$toolResultRecording;
        MCPToolExecutorService::$toolResultRecording = new ToolResultRecording(ToolResultRecording::MODE_PLAY);
        try {
            $conversation = $this->createMock(AIConversation::class);
            $conversation->method('isEvalRun')->willReturn(false);
            self::assertNull($service->executeToolCallAsBackgroundJobIfAdmitted($this->buildToolCall(), $conversation, $callMessage));
        } finally {
            MCPToolExecutorService::$toolResultRecording = $recordingBefore;
        }

        $service->declaredToolDefinition = null;
        self::assertNull($service->executeToolCallAsBackgroundJobIfAdmitted($this->buildToolCall(), $evalConversation, $callMessage), 'a tool without the attribute');
    }

    public function testTheWorkerRefusesAConversationWriteWhileTheGuardIsOpen(): void
    {
        AgentBackgroundToolCallWriteGuard::assertNoConversationWrite('persistTaskPlanSlice');

        AgentBackgroundToolCallWriteGuard::open('readDocuments');
        try {
            AgentBackgroundToolCallWriteGuard::assertNoConversationWrite('persistTaskPlanSlice');
            self::fail('a conversation write inside the guard must throw');
        } catch (AgentBackgroundToolCallWritesConversationException $writeRefusal) {
            self::assertSame(
                "Tool 'readDocuments' runs as a background job and must not write the conversation (persistTaskPlanSlice). Remove #[MCPToolRunsAsBackgroundJob] from the tool or move the write out of it.",
                $writeRefusal->getMessage()
            );
        }

        (new AgentWorkerStateResetter())->resetWorkerStateForNewJob();
        self::assertFalse(AgentBackgroundToolCallWriteGuard::isOpen(), 'the next job of the worker starts without the guard');
    }

    public function testTheOutcomeCopyTakesEveryFieldOfTheWork(): void
    {
        $outcome = $this->buildOutcome('the text', false);
        $outcome->platformNoteForModel = 'page 2 follows';
        $outcome->durationSeconds = 41.5;
        $outcome->wasRefusedByGate = false;
        $target = $this->buildToolCall();

        $target->adoptOutcomeOf($outcome);

        self::assertSame('the text', $target->result);
        self::assertSame('page 2 follows', $target->platformNoteForModel);
        self::assertSame(41.5, $target->durationSeconds);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $target->status);
        self::assertTrue($target->returnedUntrustedContent);
        self::assertSame('call-1', $target->toolCallId, 'the identity of the call stays its own');
    }

    public function testTheProviderReportsItselfAndIsNeverReadByTheCore(): void
    {
        $agentToolCallBackgroundJobProviderService = new AgentToolCallBackgroundJobProviderService();

        self::assertSame('tool.call', $agentToolCallBackgroundJobProviderService->getKind());
        self::assertFalse($agentToolCallBackgroundJobProviderService->isObservedByReading());
    }

    // ---- helpers ----

    protected function wait(AgentToolCallBackgroundJobsService $service, ToolCall $toolCall, AgentBackgroundJob $agentBackgroundJob, int $limitSeconds): ToolResult
    {
        return self::invokeMethod($service, 'waitInTheDetachWindow', [$toolCall, $agentBackgroundJob, $this->buildStoredRow((int)$agentBackgroundJob->id, null), $limitSeconds, microtime(true)]);
    }

    protected function buildJob(int $jobId): AgentBackgroundJob
    {
        $agentBackgroundJob = new AgentBackgroundJob();
        $agentBackgroundJob->id = $jobId;
        $agentBackgroundJob->toolName = 'readDocuments';
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_RUNNING;
        $agentBackgroundJob->startedAt = DateTime::fromTimestamp(1_800_000_000 - 95);
        return $agentBackgroundJob;
    }

    protected function buildStoredRow(int $jobId, ?ToolCall $outcomeToolCall): AgentBackgroundToolCall
    {
        $agentBackgroundToolCall = new AgentBackgroundToolCall();
        $agentBackgroundToolCall->id = 5;
        $agentBackgroundToolCall->agentBackgroundJobId = $jobId;
        $agentBackgroundToolCall->toolName = 'readDocuments';
        $agentBackgroundToolCall->executionStartedAt = DateTime::fromTimestamp(1_800_000_000 - 95);
        $agentBackgroundToolCall->endedAt = $outcomeToolCall !== null ? DateTime::fromTimestamp(1_800_000_000) : null;
        $agentBackgroundToolCall->outcomeToolCall = $outcomeToolCall;
        return $agentBackgroundToolCall;
    }

    protected function buildToolCall(): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call-1';
        $toolCall->name = 'readDocuments';
        return $toolCall;
    }

    protected function buildOutcome(string $resultText, bool $failed): ToolCall
    {
        $outcome = new ToolCall();
        $outcome->toolCallId = 'call-in-worker';
        $outcome->name = 'readDocuments';
        $failed ? $outcome->markFailed() : $outcome->markCompleted();
        $outcome->result = $resultText;
        $outcome->returnedUntrustedContent = true;
        return $outcome;
    }
}
