<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\TaskPlanRecord;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentCompletedToolCallFollowUpsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;
use DDD\Domain\Base\Entities\StaticRegistry;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\RunReleaseWakingWorkServiceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The plan note on a call the platform refused for now ({@see ToolCall::isRefusedTemporarily()}), written by the work
 * after the call's step ({@see AgentCompletedToolCallFollowUpsService::runAfterStepWorkOfToolCall()}) into the call's
 * appendix before its row is persisted: while work runs whose end wakes the conversation, the item waits for that end;
 * otherwise it is marked blocked and retryable. No note without an active plan with open items, none on a plain failure.
 */
class TemporarilyRefusedToolCallPlanNoteTest extends IntegrationTestCase
{
    protected RunReleaseWakingWorkServiceDouble $wakingWorkService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wakingWorkService = new RunReleaseWakingWorkServiceDouble();
        $this->replaceService(AgentWakingWorkService::class, $this->wakingWorkService);
        StaticRegistry::$entityServices = [];
    }

    public function testWhileWorkThatWakesRunsTheItemWaitsForItsEnd(): void
    {
        $this->wakingWorkService->wakingWorkRuns = true;
        $toolCall = $this->runAfterStepWorkOf($this->temporarilyRefusedShellCall(), $this->conversationWithPlan(true));

        self::assertSame(TaskPlan::NOTE_AFTER_TEMPORARY_REFUSAL_WHILE_WORK_WAKES, $toolCall->resultAppendix);
        self::assertSame(
            'PLAN: this call was not run. The item it belongs to stays open: work that still runs wakes you when it ends — do the item then. Do not repeat the call before that and set no wake-up for it; your answer says that this part has not started and why.',
            $toolCall->resultAppendix
        );
        self::assertStringEndsWith("\n" . $toolCall->resultAppendix, (string)($toolCall->toOpenAiToolResultArray()['content'] ?? ''), 'the note rides the result on the wire');
    }

    public function testWithoutWorkThatWakesTheItemIsMarkedBlockedAndRetryable(): void
    {
        $toolCall = $this->runAfterStepWorkOf($this->temporarilyRefusedShellCall(), $this->conversationWithPlan(true));

        self::assertSame(
            'PLAN: this call was not run. Do not repeat it now: mark the item it belongs to blocked with "retryable": true and the reason as statusNote, in the same set_task_status call as your other ticks; your answer says what was not done and why.',
            $toolCall->resultAppendix
        );
    }

    public function testNoNoteWithoutAnActivePlanWithOpenItems(): void
    {
        self::assertNull($this->runAfterStepWorkOf($this->temporarilyRefusedShellCall(), $this->conversationWithPlan(null))->resultAppendix, 'no plan');
        self::assertNull($this->runAfterStepWorkOf($this->temporarilyRefusedShellCall(), $this->conversationWithPlan(false))->resultAppendix, 'every item settled');
        self::assertSame([], $this->wakingWorkService->questions, 'the waking work is read only for a note');
    }

    public function testNoNoteOnABusyServiceThatNamesItsRetry(): void
    {
        $toolCall = $this->shellCall();
        $busyServiceResult = new ToolResult('{"content":[{"type":"text","text":"Execution failed for Tool \'shell\': ' . MCPToolExecutorService::TRANSIENT_SERVICE_REFUSAL_MARK . ' — a temporary refusal, not an error of the arguments. Retry the same call in about 24 s; do not mark the work blocked for it."}]}', true);
        $busyServiceResult->refusalIsTemporary = true;
        $toolCall->applyExecutionOutcome($busyServiceResult);
        $toolCall->result = $busyServiceResult->content;

        self::assertTrue($toolCall->isRefusedTemporarily());
        self::assertNull($this->runAfterStepWorkOf($toolCall, $this->conversationWithPlan(true))->resultAppendix, 'its answer names the retry: no note to hold the call back');
    }

    public function testNoNoteOnAPlainFailure(): void
    {
        $toolCall = $this->shellCall();
        $toolCall->applyExecutionOutcome(new ToolResult('{"content":[{"type":"text","text":"Execution failed for Tool \'shell\': Nothing run: command is missing."}]}', true));

        self::assertNull($this->runAfterStepWorkOf($toolCall, $this->conversationWithPlan(true))->resultAppendix);
    }

    protected function runAfterStepWorkOf(ToolCall $toolCall, AIConversation $conversation): ToolCall
    {
        $callMessage = new AIConversationMessage();
        $callMessage->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $callMessage->toolCall = $toolCall;
        /** @var AIConversationAgentService $agentChildTurnRunner */
        $agentChildTurnRunner = self::instantiateWithoutConstructor(AIConversationAgentService::class);
        (new AgentCompletedToolCallFollowUpsService())->runAfterStepWorkOfToolCall(
            AgentRun::forTurnEntry(),
            $agentChildTurnRunner,
            $conversation,
            $toolCall,
            $callMessage,
            0,
            AgentTransientMessageIds::startingAt(10),
            null,
            null,
            false,
            false
        );
        return $toolCall;
    }

    /** @param bool|null $withOpenItem null = no plan; false = every item settled */
    protected function conversationWithPlan(?bool $withOpenItem): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();
        if ($withOpenItem === null) {
            return $conversation;
        }
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->taskPlan = TaskPlan::fromRepositoryArray(['items' => [
            ['text' => 'Command 1', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE, 'statusNote' => 'job #215'],
            ['text' => 'Command 3', 'key' => '2', 'status' => $withOpenItem ? TaskPlanItem::STATUS_OPEN : TaskPlanItem::STATUS_DONE, 'statusNote' => $withOpenItem ? null : 'job #217'],
        ], 'highestItemKeyNumber' => 2]);
        $conversation->agentWorkingState = $agentWorkingState;
        return $conversation;
    }

    protected function temporarilyRefusedShellCall(): ToolCall
    {
        $toolResult = new ToolResult('{"content":[{"type":"text","text":"Two commands already run in the background (#215, #216): wait for one or stop one before another long command. Nothing was run."}],"isError":true}', true);
        $toolResult->refusalIsTemporary = true;
        $toolCall = $this->shellCall();
        $toolCall->applyExecutionOutcome($toolResult);
        $toolCall->result = $toolResult->content;
        return $toolCall;
    }

    protected function shellCall(): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_3';
        $toolCall->name = 'shell';
        $toolCall->arguments = ['command' => 'sleep 120 && echo c', 'background' => true];
        return $toolCall;
    }

    protected static function instantiateWithoutConstructor(string $class): object
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }
}
