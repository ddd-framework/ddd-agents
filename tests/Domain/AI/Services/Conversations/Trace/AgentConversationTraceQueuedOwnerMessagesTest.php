<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentActivityLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\DelegationResults;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTrace;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Services\Conversations\AgentActivityLinesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * The turn trace tells what really ran: an owner message that arrived while a turn ran starts no turn of its own (the
 * running turn took it up, or the loop started the next turn for it once that turn had ended); a `wait_for_sub_agents`
 * call the tool refused by design is no failure; a sub-agent run that answered with the serialized response of a tool
 * reads as the text of that response.
 */
class AgentConversationTraceQueuedOwnerMessagesTest extends UnitTestCase
{
    protected const int START_TIMESTAMP = 1_800_000_000;

    protected const string REFUSAL_ON_AN_OWNER_TURN = 'Not done: wait_for_sub_agents ends only a turn that a sub-agent notification started. This turn answers '
        . 'the owner — answer them now (say in ONE sentence what is still running).';

    public function testAnOwnerMessageWrittenBeforeTheFirstStepIsAQueuedMessageOfTheRunningTurn(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(11, 0, 'Count the worlds'),
            $this->buildOwnerMessage(12, 1, 'and the campaigns too'),
            $this->buildToolCallMessage(13, 2, 'countRows', isCompleted: true),
            $this->buildOwnerInboundNote(14, 3, [1], inputTokens: 300),
            $this->buildAssistantAnswer(15, 4, 'Twelve worlds, forty campaigns.'),
        ];
        // the events of the turn name the newest owner message of their moment
        $traceService->fixtureTurnEvents = [
            $this->buildTurnEvent(AIConversationTurnEvent::KIND_ACTIVITY_LINE, 1, 2, 3, ['line' => 'Counting.', 'state' => 'finished', 'toolCallMessageId' => 13]),
            $this->buildTurnEvent(AIConversationTurnEvent::KIND_TURN_END, 1, null, 5, ['outcome' => 'answered']),
        ];

        $agentTurnTraces = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG));

        self::assertSame(1, $agentTurnTraces->totalTurnCount, 'the second owner message started no turn');
        $turn = $agentTurnTraces->getElements()[0];
        self::assertSame(11, $turn->initiatorMessageId);
        self::assertFalse($turn->isStartedForQueuedOwnerMessage);
        self::assertSame([15], $turn->answerMessageIds, 'the answer belongs to the turn that produced it');
        self::assertSame(1, $turn->toolCallCount);
        self::assertSame('answered', $turn->outcome);
        self::assertCount(1, $turn->queuedMessages);
        $queuedMessage = $turn->queuedMessages[0];
        self::assertSame(12, $queuedMessage->messageId);
        self::assertSame(1, $queuedMessage->messageIndex);
        self::assertSame('and the campaigns too', $queuedMessage->text);
        self::assertSame(AgentTurnTrace::INITIATOR_AUTHOR_OWNER, $queuedMessage->authorKind);
        self::assertTrue($queuedMessage->isQueuedDuringRun);
        self::assertSame(1, $queuedMessage->arrivedDuringTurnNumber);
        self::assertSame(1, $queuedMessage->handledInTurnNumber, 'the running turn took the message up');
        self::assertSame(14, $queuedMessage->foldSignalMessageId);
        $toolCallSteps = array_values(array_filter($turn->steps->getElements(), static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_TOOL_CALL));
        self::assertSame('Counting.', $toolCallSteps[0]->line);
        self::assertContains(AgentTraceStep::KIND_SIGNAL, array_map(static fn (AgentTraceStep $step): string => $step->kind, $turn->steps->getElements()), 'the note is a step of the turn');
    }

    public function testAnOwnerMessageWrittenWhileTheTurnWorksStaysInThatTurnWhenTheLoopHandsItOver(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(11, 0, 'Count the worlds'),
            $this->buildToolCallMessage(12, 1, 'countRows', isCompleted: true),
            $this->buildOwnerMessage(13, 2, 'only the active ones'),
            $this->buildToolCallMessage(14, 3, 'countRows', isCompleted: true),
            $this->buildOwnerInboundNote(15, 4, [2]),
            $this->buildAssistantAnswer(16, 5, 'Nine active worlds.'),
            $this->buildOwnerMessage(17, 6, 'Thanks'),
            $this->buildAssistantAnswer(18, 7, 'You are welcome.'),
        ];

        $agentTurnTraces = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of());

        self::assertSame(2, $agentTurnTraces->totalTurnCount);
        self::assertSame(2, $agentTurnTraces->getElements()[0]->toolCallCount);
        self::assertSame([16], $agentTurnTraces->getElements()[0]->answerMessageIds);
        self::assertSame(13, $agentTurnTraces->getElements()[0]->queuedMessages[0]->messageId);
        self::assertSame(1, $agentTurnTraces->getElements()[0]->queuedMessages[0]->handledInTurnNumber);
        self::assertSame(17, $agentTurnTraces->getElements()[1]->initiatorMessageId, 'a message written after the answer starts a turn');
        self::assertSame([], $agentTurnTraces->getElements()[1]->queuedMessages->getElements());
        self::assertNull($agentTurnTraces->getElements()[1]->initiatorMessage->isQueuedDuringRun);
    }

    public function testTheLoopStartsTheNextTurnForAQueuedMessageOnceTheRunningTurnHasEnded(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(11, 0, 'Let two sub-agents count'),
            $this->buildToolCallMessage(12, 1, 'countRows', isCompleted: true),
            $this->buildOwnerMessage(13, 2, 'How long will it take?'),
            // the turn ends without a text: the wait is accepted
            $this->buildToolCallMessage(14, 3, WaitForSubAgentsTool::NAME, isCompleted: true),
            // the release finds the message and starts the loop again with its note
            $this->buildOwnerInboundNote(15, 4, [2]),
            $this->buildAssistantAnswer(16, 5, 'About a minute.'),
        ];
        $traceService->fixtureTurnEvents = [
            // both name the queued message; neither carries a position: the time tells the turn
            $this->buildTurnEvent(AIConversationTurnEvent::KIND_TURN_END, 2, null, 3, ['outcome' => 'awaitingSubAgents']),
            $this->buildTurnEvent(AIConversationTurnEvent::KIND_TURN_END, 2, null, 6, ['outcome' => 'answered']),
        ];

        $agentTurnTraces = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of());

        self::assertSame(2, $agentTurnTraces->totalTurnCount);
        [$firstTurn, $secondTurn] = $agentTurnTraces->getElements();
        self::assertSame(11, $firstTurn->initiatorMessageId);
        self::assertSame([], $firstTurn->answerMessageIds);
        self::assertSame(2, $firstTurn->toolCallCount);
        self::assertSame('awaitingSubAgents', $firstTurn->outcome);
        self::assertSame(13, $firstTurn->queuedMessages[0]->messageId);
        self::assertSame(1, $firstTurn->queuedMessages[0]->arrivedDuringTurnNumber);
        self::assertSame(2, $firstTurn->queuedMessages[0]->handledInTurnNumber, 'the next turn took the message up');
        self::assertSame(15, $firstTurn->queuedMessages[0]->foldSignalMessageId);

        self::assertTrue($secondTurn->isStartedForQueuedOwnerMessage);
        self::assertSame(15, $secondTurn->startedBySignalMessageId);
        self::assertSame(13, $secondTurn->initiatorMessageId, 'the queued message is the message the turn answers');
        self::assertSame(2, $secondTurn->initiatorMessageIndex);
        self::assertSame('How long will it take?', $secondTurn->initiatorTextExcerpt);
        self::assertTrue($secondTurn->initiatorMessage->isQueuedDuringRun);
        self::assertSame(1, $secondTurn->initiatorMessage->arrivedDuringTurnNumber);
        self::assertSame(2, $secondTurn->initiatorMessage->handledInTurnNumber);
        self::assertSame([16], $secondTurn->answerMessageIds);
        self::assertSame('answered', $secondTurn->outcome);
        self::assertSame([], $secondTurn->queuedMessages->getElements());
    }

    public function testAnOwnerMessageNoNoteQuotesStartsATurnUnlessTheConversationStillRunsTheTurn(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(11, 0, 'Count the worlds'),
            $this->buildToolCallMessage(12, 1, 'countRows', isCompleted: true),
            $this->buildOwnerMessage(13, 2, 'only the active ones'),
        ];

        $atRest = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of());
        self::assertSame(2, $atRest->totalTurnCount, 'no note and no live turn: the message starts a turn');

        $runningConversation = $this->buildConversation();
        $runningConversation->runState = AIConversationRunState::RUNNING;
        $running = $traceService->buildTurnTraces($runningConversation, AgentTraceOptions::of());
        self::assertSame(1, $running->totalTurnCount);
        self::assertSame(13, $running->getElements()[0]->queuedMessages[0]->messageId);
        self::assertNull($running->getElements()[0]->queuedMessages[0]->handledInTurnNumber, 'no turn has taken the message up yet');
    }

    public function testAWaitRefusedOnATurnThatOwesAnAnswerIsRefusedNotFailed(): void
    {
        $refusedWait = $this->buildToolCallMessage(12, 1, WaitForSubAgentsTool::NAME, isCompleted: false, result: self::REFUSAL_ON_AN_OWNER_TURN);
        $failedTool = $this->buildToolCallMessage(13, 2, 'countRows', isCompleted: false, result: 'The table is locked.');
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(11, 0, 'Count'), $refusedWait, $failedTool, $this->buildAssistantAnswer(14, 3, 'Still counting.')];
        $traceService->fixtureTurnEvents = [
            $this->buildTurnEvent(AIConversationTurnEvent::KIND_ACTIVITY_LINE, 0, 1, 2, ['line' => 'Waiting did not work.', 'state' => 'failed', 'toolCallMessageId' => 12]),
            $this->buildTurnEvent(AIConversationTurnEvent::KIND_ACTIVITY_LINE, 0, 2, 3, ['line' => 'Counting did not work.', 'state' => 'failed', 'toolCallMessageId' => 13]),
        ];

        $steps = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of())->getElements()[0]->steps;
        $stepsByMessageId = [];
        foreach ($steps as $step) {
            $stepsByMessageId[$step->messageId] = $step;
        }

        self::assertSame(AgentTraceStep::STATUS_REFUSED, $stepsByMessageId[12]->status);
        self::assertSame(AIConversationMessage::STATUS_FAILED, $stepsByMessageId[12]->storedStatus);
        self::assertSame(WaitForSubAgentsTool::REFUSAL_REASON_TURN_ANSWERS_OWNER, $stepsByMessageId[12]->refusalReason);
        self::assertNull($stepsByMessageId[12]->line, 'a line that narrated the refusal as a failure is not shown');
        self::assertTrue($stepsByMessageId[12]->isSilent);
        self::assertSame(AIConversationMessage::STATUS_FAILED, $stepsByMessageId[13]->status, 'a failed tool call stays failed');
        self::assertNull($stepsByMessageId[13]->storedStatus);
        self::assertNull($stepsByMessageId[13]->refusalReason);
        self::assertSame('Counting did not work.', $stepsByMessageId[13]->line);
    }

    public function testTheNarratorSkipsARefusedWaitAndStillTellsAFailedToolCall(): void
    {
        $activityLinesService = new class extends AgentActivityLinesService {
            public function __construct()
            {
            }
        };
        $stateOf = new ReflectionMethod(AgentActivityLinesService::class, 'stateOf');

        $refusedWait = $this->buildToolCallMessage(12, 1, WaitForSubAgentsTool::NAME, isCompleted: false, result: self::REFUSAL_ON_AN_OWNER_TURN);
        self::assertSame(AgentActivityLine::STATE_SKIPPED, $stateOf->invoke($activityLinesService, $refusedWait), 'a refused wait is no failure the owner is told');
        $failedTool = $this->buildToolCallMessage(13, 2, 'countRows', isCompleted: false, result: 'The table is locked.');
        self::assertSame(AgentActivityLine::STATE_FAILED, $stateOf->invoke($activityLinesService, $failedTool));
        $acceptedWait = $this->buildToolCallMessage(14, 3, WaitForSubAgentsTool::NAME, isCompleted: true);
        self::assertSame(AgentActivityLine::STATE_FINISHED, $stateOf->invoke($activityLinesService, $acceptedWait));
    }

    public function testEveryRefusalOfTheWaitToolReadsBackAsItsReason(): void
    {
        self::assertSame(WaitForSubAgentsTool::REFUSAL_REASON_TURN_ANSWERS_OWNER, WaitForSubAgentsTool::findRefusalReasonOfResultText(self::REFUSAL_ON_AN_OWNER_TURN));
        self::assertSame(
            WaitForSubAgentsTool::REFUSAL_REASON_OWNER_WROTE_DURING_TURN,
            WaitForSubAgentsTool::findRefusalReasonOfResultText("Not done: the owner wrote while you worked — this turn answers them now.\n(message 4) \"stop\"")
        );
        self::assertSame(
            WaitForSubAgentsTool::REFUSAL_REASON_NO_SUB_AGENT_RUNNING,
            WaitForSubAgentsTool::findRefusalReasonOfResultText('Not done: no sub-agent is running any more — every result is in the notifications above. Answer the owner now.')
        );
        self::assertSame(WaitForSubAgentsTool::REFUSAL_REASON_OTHER, WaitForSubAgentsTool::findRefusalReasonOfResultText('Not done: something a later version says.'));
        self::assertNull(WaitForSubAgentsTool::findRefusalReasonOfResultText('Waiting for sub-agents #1, #2 — each one\'s end arrives as a notification.'));
        self::assertNull(WaitForSubAgentsTool::findRefusalReasonOfResultText(null));
    }

    public function testARunThatAnsweredWithAToolResponseReadsAsTheTextOfThatResponse(): void
    {
        $toolResponse = (string)json_encode(['content' => [['type' => 'text', 'text' => "Rows 1–1 of 1\ncount: 12"]], 'isError' => false]);
        $delegateCall = $this->buildToolCallMessage(12, 1, DelegateTool::NAME, isCompleted: true);
        $subAgentRecord = new DelegationSubAgentRecord();
        $subAgentRecord->number = 1;
        $subAgentRecord->task = AgentDelegationToolRunTask::forToolCall('countRows', ['table' => 'worlds']);
        $subAgentRecord->childConversationId = 501;
        $run = DelegationSubAgentRun::queued(1, DateTime::fromTimestamp(self::START_TIMESTAMP));
        $run->status = DelegationSubAgentRun::STATUS_COMPLETED;
        $run->verdict = $toolResponse;
        $subAgentRecord->runs->add($run);
        $delegationResults = new DelegationResults();
        $delegationResults->subAgent = $subAgentRecord;
        $delegateCall->delegationResults = $delegationResults;
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(11, 0, 'Count'), $delegateCall];
        $conversation = $this->buildConversation();

        $stepsSubAgent = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of())->getElements()[0]->steps[0]->subAgent;
        self::assertSame(AgentDelegationTask::KIND_TOOL_RUN, $stepsSubAgent->taskKind);
        self::assertSame('countRows', $stepsSubAgent->toolName);
        self::assertSame('executeTool', $stepsSubAgent->operationName);
        self::assertSame("Rows 1–1 of 1\ncount: 12", $stepsSubAgent->resultText);
        self::assertSame("Rows 1–1 of 1\ncount: 12", $stepsSubAgent->verdictText);
        self::assertTrue($stepsSubAgent->runs[0]->isToolResponse);
        self::assertFalse($stepsSubAgent->runs[0]->isError);
        self::assertSame("Rows 1–1 of 1\ncount: 12", $stepsSubAgent->runs[0]->resultText);
        self::assertNull($stepsSubAgent->runs[0]->verdict, 'the serialized response is a DEBUG field');

        $debugSubAgent = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0]->steps[0]->subAgent;
        self::assertSame($toolResponse, $debugSubAgent->runs[0]->verdict);
        self::assertSame("Rows 1–1 of 1\ncount: 12", $debugSubAgent->runs[0]->resultText);
        self::assertSame("Rows 1–1 of 1\ncount: 12", $debugSubAgent->verdictText);
    }

    public function testAStoredAnswerReadsAsItsTextAlsoWhenTheResponseWasStoredCut(): void
    {
        $toolResponse = (string)json_encode(['content' => [['type' => 'text', 'text' => 'Rows 1–10 of 463: "alpha", "beta" and more']], 'isError' => false]);

        $plainReading = AgentTraceSubAgentRun::readResultOfStoredText('All numbers match');
        self::assertSame(['All numbers match', false, false], [$plainReading->text, $plainReading->isToolResponse, $plainReading->isError]);
        $cutReading = AgentTraceSubAgentRun::readResultOfStoredText(substr($toolResponse, 0, 60));
        $cutText = $cutReading->text;
        self::assertTrue($cutReading->isToolResponse);
        self::assertStringStartsWith('Rows 1–10 of 463', $cutText);
        self::assertStringNotContainsString('{"content"', $cutText);
        $failedResponse = (string)json_encode(['content' => [['type' => 'text', 'text' => 'The table is locked.']], 'isError' => true]);
        $failedReading = AgentTraceSubAgentRun::readResultOfStoredText($failedResponse);
        self::assertSame(['The table is locked.', true, true], [$failedReading->text, $failedReading->isToolResponse, $failedReading->isError]);
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 7;
        $conversation->runState = AIConversationRunState::IDLE;
        return $conversation;
    }

    protected function buildMessage(int $id, int $index, string $role, string $authorType, string $messageType): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->role = $role;
        $message->authorType = $authorType;
        $message->messageType = $messageType;
        $message->status = AIConversationMessage::STATUS_COMPLETED;
        $message->changeHistory = new ChangeHistory();
        // one row per second, so a time tells which row an event without a position was written after
        $message->changeHistory->createdTime = DateTime::fromTimestamp(self::START_TIMESTAMP + $index);
        return $message;
    }

    protected function buildOwnerMessage(int $id, int $index, string $text): AIConversationMessage
    {
        $message = $this->buildMessage($id, $index, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, AIConversationMessage::MESSAGE_TEXT);
        $message->message = $text;
        return $message;
    }

    protected function buildAssistantAnswer(int $id, int $index, string $text): AIConversationMessage
    {
        $message = $this->buildMessage($id, $index, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TEXT);
        $message->message = $text;
        $message->inputTokens = 100;
        $message->outputTokens = 20;
        return $message;
    }

    protected function buildToolCallMessage(int $id, int $index, string $toolName, bool $isCompleted, string $result = 'done'): AIConversationMessage
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_' . $id;
        $toolCall->name = $toolName;
        $toolCall->arguments = [];
        $toolCall->result = $result;
        $toolCall->status = $isCompleted ? AIConversationMessage::STATUS_COMPLETED : AIConversationMessage::STATUS_FAILED;
        $message = $this->buildMessage($id, $index, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TOOL_CALL);
        $message->status = $toolCall->status;
        $message->toolCall = $toolCall;
        return $message;
    }

    /**
     * The note of the platform about owner messages that arrived while a turn ran.
     *
     * @param int[] $quotedOwnerMessageIndexes
     */
    protected function buildOwnerInboundNote(int $id, int $index, array $quotedOwnerMessageIndexes, int $inputTokens = 0): AIConversationMessage
    {
        $message = $this->buildMessage($id, $index, AIConversationMessage::ROLE_SYSTEM, AIConversationMessage::AUTHOR_AGENT, AIConversationMessage::MESSAGE_SIGNAL);
        $message->signalSource = AIConversationMessage::SIGNAL_SOURCE_MID_TURN_OWNER_INBOUND;
        $quotedRows = [];
        foreach ($quotedOwnerMessageIndexes as $quotedOwnerMessageIndex) {
            $quotedRows[] = '(message ' . $quotedOwnerMessageIndex . ') "…"';
        }
        $message->message = 'The owner wrote while you worked: ' . implode(' · ', $quotedRows);
        $message->inputTokens = $inputTokens;
        return $message;
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function buildTurnEvent(string $kind, int $initiatorIndex, ?int $evaluationIndex, int $secondsAfterStart, array $payload): AIConversationTurnEvent
    {
        $turnEvent = AIConversationTurnEvent::newInstance();
        $turnEvent->aiConversationId = 7;
        $turnEvent->initiatorMessageIndex = $initiatorIndex;
        if ($evaluationIndex !== null) {
            $turnEvent->evaluationMessageIndex = $evaluationIndex;
        }
        $turnEvent->kind = $kind;
        $turnEvent->setPayloadArray($payload);
        $turnEvent->changeHistory = new ChangeHistory();
        $turnEvent->changeHistory->createdTime = DateTime::fromTimestamp(self::START_TIMESTAMP + $secondsAfterStart);
        return $turnEvent;
    }
}
