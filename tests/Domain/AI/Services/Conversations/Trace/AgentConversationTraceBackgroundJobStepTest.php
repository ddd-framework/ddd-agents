<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The job a tool call started stands at the step of that call (`AgentTraceStep::$backgroundJob`): its facts at the
 * STEPS and the DEBUG level, never its reference, workspace or outcome; one read per window; none at RESULT.
 */
class AgentConversationTraceBackgroundJobStepTest extends UnitTestCase
{
    protected const int START_TIMESTAMP = 1_800_000_000;

    public function testTheJobOfACallStandsAtTheStepOfThatCallAtStepsAndDebug(): void
    {
        $traceService = $this->buildTraceServiceWithOneJob();
        $conversation = $this->buildConversation();

        foreach ([AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::DETAIL_LEVEL_DEBUG] as $detailLevel) {
            $agentTurnTraces = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of($detailLevel));
            $toolCallSteps = $this->toolCallStepsOf($agentTurnTraces);
            self::assertCount(2, $toolCallSteps, $detailLevel);
            $jobOfStep = $toolCallSteps[0]->backgroundJob;
            self::assertInstanceOf(AgentTraceBackgroundJob::class, $jobOfStep, $detailLevel);
            self::assertSame(12, $jobOfStep->id);
            self::assertSame('sandbox.exec', $jobOfStep->kind);
            self::assertSame('npm run build', $jobOfStep->label);
            self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $jobOfStep->state);
            self::assertSame(4, $jobOfStep->checkCount);
            self::assertSame(AgentBackgroundJob::REPORT_KIND_NOTIFICATION, $jobOfStep->reportKind);
            self::assertSame(self::START_TIMESTAMP + 2, $jobOfStep->startedAt?->getTimestamp());
            self::assertSame(self::START_TIMESTAMP + 600, $jobOfStep->deadlineAt?->getTimestamp());
            self::assertNull($toolCallSteps[1]->backgroundJob, 'a call that started no job carries none');
            $wire = (string)json_encode($agentTurnTraces->toObject());
            self::assertStringNotContainsString('sandbox-7:exec-3', $wire, 'the provider\'s reference never leaves the server');
            self::assertStringNotContainsString('workspace-of-the-job', $wire);
            self::assertStringNotContainsString('exit 0', $wire, 'the outcome is no part of the step');
        }
        self::assertSame([2, 3], $traceService->askedBackgroundJobMessageIds, 'one read for the tool-call rows of the window');
        self::assertSame(2, $traceService->readCalls['backgroundJobs'], 'one read per trace');
    }

    public function testTheResultLevelReadsNoJob(): void
    {
        $traceService = $this->buildTraceServiceWithOneJob();

        $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_RESULT));

        self::assertArrayNotHasKey('backgroundJobs', $traceService->readCalls);
    }

    public function testARowWithoutIdGetsNoJobAndTheNewestJobOfARowWins(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $olderJob = $this->buildJob(12, 2);
        $newerJob = $this->buildJob(13, 2);
        $backgroundJobs = AgentBackgroundJobs::newInstance();
        $backgroundJobs->setAddAsChild(false);
        $backgroundJobs->add($olderJob, $newerJob);

        $agentTraceStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_TOOL_CALL);
        $traceService->applyBackgroundJobOfToolCallMessage($agentTraceStep, $backgroundJobs, null);
        self::assertNull($agentTraceStep->backgroundJob);
        $traceService->applyBackgroundJobOfToolCallMessage($agentTraceStep, $backgroundJobs, 99);
        self::assertNull($agentTraceStep->backgroundJob);
        $traceService->applyBackgroundJobOfToolCallMessage($agentTraceStep, $backgroundJobs, 2);
        self::assertSame(13, $agentTraceStep->backgroundJob?->id);
    }

    public function testTheResultRowOfAJobIsMarkedAndIsNoCallOfTheModelStepBeforeIt(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $modelStepCallMessage = $this->buildToolCallMessage(2, 1, 'shell', ['command' => 'npm run build']);
        $modelStepCallMessage->inputTokens = 1200;
        $modelStepCallMessage->outputTokens = 40;
        $resultMessage = $this->buildToolCallMessage(3, 2, 'readDocuments', ['paths' => ['external/24']]);
        $resultMessage->toolCall->toolCallId = 'bgjob-12';
        $resultMessage->toolCall->isBackgroundJobResult = true;
        $resultMessage->toolCall->backgroundJobId = 12;
        $resultMessage->toolCall->result = 'R-01: 120 EUR';
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Read the invoices'), $modelStepCallMessage, $resultMessage];
        $traceService->fixtureBackgroundJobs = [];

        foreach ([AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::DETAIL_LEVEL_DEBUG] as $detailLevel) {
            $agentTurnTraces = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of($detailLevel));
            $toolCallSteps = $this->toolCallStepsOf($agentTurnTraces);
            self::assertCount(2, $toolCallSteps, $detailLevel);
            self::assertNull($toolCallSteps[0]->resultOfBackgroundJobId, $detailLevel . ': a call of the model');
            self::assertSame(12, $toolCallSteps[1]->resultOfBackgroundJobId, $detailLevel . ': the result row of job #12');
        }
        $debugTraces = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG));
        $modelCallSteps = array_values(array_filter(
            $debugTraces->getElements()[0]->steps->getElements(),
            static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_MODEL_CALL
        ));
        self::assertCount(1, $modelCallSteps);
        self::assertSame(['shell'], $modelCallSteps[0]->modelCall?->toolNames, 'the model step lists only its own call');
        self::assertSame(1, $modelCallSteps[0]->modelCall?->toolCallCount);
    }

    protected function buildTraceServiceWithOneJob(): AgentConversationTraceServiceWithFixtureReads
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(1, 0, 'Build the project'),
            $this->buildToolCallMessage(2, 1, 'shell', ['command' => 'npm run build']),
            $this->buildToolCallMessage(3, 2, 'readFile', ['path' => 'README.md']),
        ];
        $traceService->fixtureBackgroundJobs = [$this->buildJob(12, 2)];
        return $traceService;
    }

    protected function buildJob(int $id, int $toolCallMessageId): AgentBackgroundJob
    {
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->id = $id;
        $agentBackgroundJob->rootConversationId = 7;
        $agentBackgroundJob->startedByConversationId = 7;
        $agentBackgroundJob->toolCallMessageId = $toolCallMessageId;
        $agentBackgroundJob->toolCallId = 'call_' . $toolCallMessageId;
        $agentBackgroundJob->toolName = 'shell';
        $agentBackgroundJob->accountId = 5;
        $agentBackgroundJob->workspaceKey = 'workspace-of-the-job';
        $agentBackgroundJob->kind = 'sandbox.exec';
        $agentBackgroundJob->reference = 'sandbox-7:exec-3';
        $agentBackgroundJob->label = 'npm run build';
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_SUCCEEDED;
        $agentBackgroundJob->delivery = AgentBackgroundJob::DELIVERY_RESUME;
        $agentBackgroundJob->startedAt = DateTime::fromTimestamp(self::START_TIMESTAMP + 2);
        $agentBackgroundJob->deadlineAt = DateTime::fromTimestamp(self::START_TIMESTAMP + 600);
        $agentBackgroundJob->checkCount = 4;
        $agentBackgroundJob->lastCheckedAt = DateTime::fromTimestamp(self::START_TIMESTAMP + 250);
        $agentBackgroundJob->endedAt = DateTime::fromTimestamp(self::START_TIMESTAMP + 252);
        $agentBackgroundJob->reportedAt = DateTime::fromTimestamp(self::START_TIMESTAMP + 253);
        $agentBackgroundJob->reportKind = AgentBackgroundJob::REPORT_KIND_NOTIFICATION;
        $agentBackgroundJob->outcome = AgentBackgroundJobOutcome::create('exit 0 · 252 s', null, 0, 252.0);
        return $agentBackgroundJob;
    }

    /**
     * @return AgentTraceStep[] the TOOL_CALL steps of the first turn
     */
    protected function toolCallStepsOf(AgentTurnTraces $agentTurnTraces): array
    {
        return array_values(array_filter(
            $agentTurnTraces->getElements()[0]->steps->getElements(),
            static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_TOOL_CALL
        ));
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 7;
        $conversation->runState = AIConversationRunState::IDLE;
        return $conversation;
    }

    protected function buildOwnerMessage(int $id, int $index, string $text): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->status = AIConversationMessage::STATUS_COMPLETED;
        $message->message = $text;
        return $message;
    }

    /** @param array<string, string> $arguments */
    protected function buildToolCallMessage(int $id, int $index, string $toolName, array $arguments): AIConversationMessage
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_' . $id;
        $toolCall->name = $toolName;
        $toolCall->arguments = $arguments;
        $toolCall->result = 'Still running in the background as job #12 (limit 600 s).';
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->durationSeconds = 30.0;
        $message = new AIConversationMessage();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->status = AIConversationMessage::STATUS_COMPLETED;
        $message->toolCall = $toolCall;
        return $message;
    }
}
