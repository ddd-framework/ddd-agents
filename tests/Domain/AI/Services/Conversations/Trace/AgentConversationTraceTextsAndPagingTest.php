<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilities;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapability;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceMessage;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTrace;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The texts the turn trace carries (the message that started a turn, the assistant's texts, the interim text of a model
 * call) and the paging facts of its three read modes; and that a step of a later window has the id it has in a read
 * from the first turn.
 */
class AgentConversationTraceTextsAndPagingTest extends UnitTestCase
{
    protected const string SECRET = 'sk-live-0123456789abcdefghij';

    public function testAPageOfTheNewestTurnsSaysWhetherOlderTurnsExistAndNeverNewerOnes(): void
    {
        $traceService = $this->buildTraceServiceWithThreeTurns();

        $newestTwo = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(limit: 2));

        self::assertSame(AgentTraceOptions::WINDOW_MODE_NEWEST, $newestTwo->windowMode);
        self::assertSame([2, 3], $this->turnNumbersOf($newestTwo));
        self::assertSame(3, $newestTwo->totalTurnCount);
        self::assertSame(2, $newestTwo->firstTurnNumber);
        self::assertSame(3, $newestTwo->lastTurnNumber);
        self::assertTrue($newestTwo->hasOlderTurns);
        self::assertFalse($newestTwo->hasNewerTurns);

        $all = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of());
        self::assertSame([1, 2, 3], $this->turnNumbersOf($all));
        self::assertFalse($all->hasOlderTurns, 'a page that starts at the first turn has no older turn');
        self::assertFalse($all->hasNewerTurns);
    }

    public function testAPageFromATurnNumberSaysWhetherTurnsExistBeforeAndAfterIt(): void
    {
        $traceService = $this->buildTraceServiceWithThreeTurns();
        $conversation = $this->buildConversation();

        $first = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(fromTurnNumber: 1, limit: 1));
        self::assertSame(AgentTraceOptions::WINDOW_MODE_FROM_TURN, $first->windowMode);
        self::assertSame([1], $this->turnNumbersOf($first));
        self::assertFalse($first->hasOlderTurns);
        self::assertTrue($first->hasNewerTurns);

        $second = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(fromTurnNumber: 2, limit: 1));
        self::assertSame([2], $this->turnNumbersOf($second), 'a turn number is the position among all turns, never one in the answer');
        self::assertSame(2, $second->firstTurnNumber);
        self::assertSame(2, $second->lastTurnNumber);
        self::assertTrue($second->hasOlderTurns);
        self::assertTrue($second->hasNewerTurns);

        $throughTheEnd = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(fromTurnNumber: 2, limit: 20));
        self::assertSame([2, 3], $this->turnNumbersOf($throughTheEnd));
        self::assertTrue($throughTheEnd->hasOlderTurns);
        self::assertFalse($throughTheEnd->hasNewerTurns);

        $beyondTheEnd = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(fromTurnNumber: 9, limit: 5));
        self::assertSame([], $beyondTheEnd->getElements());
        self::assertSame(3, $beyondTheEnd->totalTurnCount, 'the total is that of the conversation, also for an empty page');
        self::assertNull($beyondTheEnd->firstTurnNumber);
        self::assertNull($beyondTheEnd->lastTurnNumber);
        self::assertTrue($beyondTheEnd->hasOlderTurns, 'every turn of the conversation lies before a page asked beyond its end');
        self::assertFalse($beyondTheEnd->hasNewerTurns);
    }

    public function testAFollowUpReadIsNoPageAndKeepsTheTurnNumbersOfTheConversation(): void
    {
        $traceService = $this->buildTraceServiceWithThreeTurns();
        $conversation = $this->buildConversation();

        $followUp = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(afterMessageIndex: 4));
        self::assertSame(AgentTraceOptions::WINDOW_MODE_FOLLOW_UP, $followUp->windowMode);
        self::assertSame([3], $this->turnNumbersOf($followUp));
        self::assertSame(3, $followUp->totalTurnCount);
        self::assertSame(3, $followUp->firstTurnNumber);
        self::assertSame(3, $followUp->lastTurnNumber);
        self::assertFalse($followUp->hasOlderTurns, 'a follow-up read is no page: it never says that older turns exist');
        self::assertFalse($followUp->hasNewerTurns);

        $fromTheMiddle = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(afterMessageIndex: 2));
        self::assertSame([2, 3], $this->turnNumbersOf($fromTheMiddle), 'every turn that holds a row after the position, whole, through the newest');
        self::assertFalse($fromTheMiddle->hasOlderTurns);

        $nothingNew = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(afterMessageIndex: 5));
        self::assertSame([], $nothingNew->getElements());
        self::assertSame(3, $nothingNew->totalTurnCount);
        self::assertSame(5, $nothingNew->newestMessageIndex);
        self::assertNull($nothingNew->firstTurnNumber);
        self::assertFalse($nothingNew->hasOlderTurns);
        self::assertFalse($nothingNew->hasNewerTurns);

        // the follow-up position wins over a page asked in the same request
        $both = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(fromTurnNumber: 1, limit: 1, afterMessageIndex: 4));
        self::assertSame(AgentTraceOptions::WINDOW_MODE_FOLLOW_UP, $both->windowMode);
        self::assertSame([3], $this->turnNumbersOf($both));
    }

    public function testAConversationWithoutRowsHasNoTurnAndNoPagingFact(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();

        foreach ([AgentTraceOptions::of(), AgentTraceOptions::of(fromTurnNumber: 2), AgentTraceOptions::of(afterMessageIndex: 0)] as $options) {
            $agentTurnTraces = $traceService->buildTurnTraces($this->buildConversation(), $options);
            self::assertSame(0, $agentTurnTraces->totalTurnCount);
            self::assertSame([], $agentTurnTraces->getElements());
            self::assertNull($agentTurnTraces->firstTurnNumber);
            self::assertFalse($agentTurnTraces->hasOlderTurns);
            self::assertFalse($agentTurnTraces->hasNewerTurns);
        }
    }

    public function testATurnCarriesTheMessageThatStartedItAndTheAssistantsTextsAtBothLevels(): void
    {
        $ownerText = "Please check api_key=" . self::SECRET . "\n\nand tell me what you find.";
        $interimText = AIConversationMessage::PRE_CALL_MESSAGE_MARKER . ' I look it up first.';
        $interim = $this->buildAssistantText(2, 1, $interimText);
        $interim->aiModelName = 'provider.model_large';
        $answer = $this->buildAssistantText(4, 3, "It is valid.\n\nNothing else to do.");
        $answer->aiModelName = 'provider.model_large';
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(1, 0, $ownerText),
            $interim,
            $this->buildToolCallMessage(3, 2, 'checkKey'),
            $answer,
        ];

        foreach ([AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::DETAIL_LEVEL_DEBUG] as $detailLevel) {
            $turn = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of($detailLevel))->getElements()[0];
            $isDebug = $detailLevel === AgentTraceOptions::DETAIL_LEVEL_DEBUG;

            self::assertNotNull($turn->initiatorMessage, $detailLevel);
            self::assertSame(1, $turn->initiatorMessage->messageId);
            self::assertSame(0, $turn->initiatorMessage->messageIndex);
            self::assertSame(AgentTurnTrace::INITIATOR_AUTHOR_OWNER, $turn->initiatorMessage->authorKind);
            self::assertStringNotContainsString(self::SECRET, $turn->initiatorMessage->text, 'credentials are shortened in a text of the trace');
            self::assertStringContainsString("\n\nand tell me what you find.", $turn->initiatorMessage->text, 'the text is the stored one: line breaks are kept');
            self::assertFalse($turn->initiatorMessage->isTextCut);
            self::assertSame(mb_strlen($turn->initiatorMessage->text), $turn->initiatorMessage->textChars);
            self::assertNull($turn->initiatorMessage->isInterim);

            self::assertSame([2, 4], $turn->answerMessageIds);
            self::assertCount(2, $turn->answerMessages, 'one text per answer message id');
            [$interimMessage, $answerMessage] = $turn->answerMessages;
            self::assertSame(2, $interimMessage->messageId);
            self::assertSame(AgentTraceMessage::AUTHOR_KIND_ASSISTANT, $interimMessage->authorKind);
            self::assertTrue($interimMessage->isInterim, 'the model call that wrote the text also issued a tool call');
            self::assertSame('I look it up first.', $interimMessage->text, 'the status-line marker of the model is no text');
            self::assertSame(4, $answerMessage->messageId);
            self::assertSame(3, $answerMessage->messageIndex);
            self::assertFalse($answerMessage->isInterim);
            self::assertSame("It is valid.\n\nNothing else to do.", $answerMessage->text);
            self::assertSame('model large', $answerMessage->modelLabel);
            self::assertSame($isDebug ? 'provider.model_large' : null, $answerMessage->modelName, 'the name of the model is a DEBUG field');

            $modelCallSteps = array_values(array_filter(
                $turn->steps->getElements(),
                static fn (AgentTraceStep $step): bool => in_array($step->kind, [AgentTraceStep::KIND_THINKING, AgentTraceStep::KIND_MODEL_CALL], true)
            ));
            self::assertCount(2, $modelCallSteps);
            self::assertSame('m2.model', $modelCallSteps[0]->stepId);
            self::assertSame('I look it up first.', $modelCallSteps[0]->assistantText, 'the interim text stands on the step of its model call');
            self::assertSame(19, $modelCallSteps[0]->assistantTextChars);
            self::assertFalse($modelCallSteps[0]->isAssistantTextCut);
            self::assertNull($modelCallSteps[1]->assistantText, 'the answer is no interim text');
        }
    }

    public function testALongTextIsCutAtTheCapAndSaysSoAndTheWholeTextIsReadPerMessage(): void
    {
        $longText = str_repeat('word ', 5000);
        $traceService = new class extends AgentConversationTraceServiceWithFixtureReads {
            protected function findTextOrSignalMessage(AIConversation $conversation, int $messageId): ?AIConversationMessage
            {
                foreach ($this->fixtureMessages as $fixtureMessage) {
                    if (($fixtureMessage->id ?? null) === $messageId && ($fixtureMessage->messageType ?? null) !== AIConversationMessage::MESSAGE_TOOL_CALL) {
                        return $fixtureMessage;
                    }
                }
                return null;
            }
        };
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, $longText), $this->buildAssistantText(2, 1, $longText)];
        $conversation = $this->buildConversation();

        $turn = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of())->getElements()[0];

        self::assertTrue($turn->initiatorMessage->isTextCut);
        self::assertSame(AgentTraceMessage::TEXT_MAX_CHARS, mb_strlen($turn->initiatorMessage->text));
        self::assertSame(mb_strlen($longText), $turn->answerMessages[0]->textChars, 'the characters of the whole text');
        self::assertTrue($turn->answerMessages[0]->isTextCut);

        $wholeMessage = $traceService->findMessageWithWholeText($conversation, 2, AgentTraceOptions::of());
        self::assertNotNull($wholeMessage);
        self::assertFalse($wholeMessage->isTextCut);
        self::assertSame($longText, $wholeMessage->text);
        self::assertSame(AgentTraceMessage::AUTHOR_KIND_ASSISTANT, $wholeMessage->authorKind);
        self::assertSame(AgentTurnTrace::INITIATOR_AUTHOR_OWNER, $traceService->findMessageWithWholeText($conversation, 1, AgentTraceOptions::of())->authorKind);
        self::assertNull($traceService->findMessageWithWholeText($conversation, 99, AgentTraceOptions::of()));
    }

    public function testTheWidgetBlocksOfAMessageAreNamedAndStayInItsText(): void
    {
        $widgetText = "Here is the form.\n\n```widget\n{\"type\": \"OwnerForm\", \"title\": \"Address\"}\n```\n";
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Show the form'), $this->buildAssistantText(2, 1, $widgetText)];

        $turn = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of())->getElements()[0];

        self::assertNull($turn->initiatorMessage->widgetTypes);
        self::assertSame(['OwnerForm'], $turn->answerMessages[0]->widgetTypes);
        self::assertStringContainsString('"OwnerForm"', $turn->answerMessages[0]->text, 'the text is the stored one, its widget blocks included');
    }

    public function testATurnTheOwnerStoppedSaysSoAlsoWithoutItsTurnEndEvent(): void
    {
        $stoppedText = $this->buildAssistantText(3, 2, 'I stopped here at your request.');
        $stoppedText->inputTokens = null;
        $stoppedText->outputTokens = null;
        $stoppedText->signalSource = AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER;
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(1, 0, 'Do the long thing'),
            $this->buildToolCallMessage(2, 1, 'runLongThing'),
            $stoppedText,
            $this->buildOwnerMessage(4, 3, 'Thanks'),
            $this->buildAssistantText(5, 4, 'You are welcome.'),
        ];

        $agentTurnTraces = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of());

        [$stoppedTurn, $answeredTurn] = $agentTurnTraces->getElements();
        self::assertTrue($stoppedTurn->isStoppedByOwner);
        self::assertSame(AIConversationTurnEvent::OUTCOME_STOPPED_BY_OWNER, $stoppedTurn->outcome, 'the final row of the stop is stored with the stop; its event may be missing');
        self::assertSame(AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER, $stoppedTurn->answerMessages[0]->signalSource, 'the platform wrote this text in the agent\'s name');
        self::assertFalse($stoppedTurn->answerMessages[0]->isInterim);
        self::assertNull($stoppedTurn->answerMessages[0]->modelLabel, 'no model wrote the text of a stop');
        self::assertFalse($answeredTurn->isStoppedByOwner);
        self::assertNull($answeredTurn->outcome);
        self::assertNull($answeredTurn->answerMessages[0]->signalSource);
    }

    public function testAStopToldByItsTurnEndEventAloneIsAStoppedTurnAsWell(): void
    {
        // the final row of a stop written before the marker existed: the event of the turn end names the stop
        $turnEndEvent = AIConversationTurnEvent::newInstance();
        $turnEndEvent->aiConversationId = 7;
        $turnEndEvent->initiatorMessageIndex = 0;
        $turnEndEvent->kind = AIConversationTurnEvent::KIND_TURN_END;
        $turnEndEvent->site = 'turn';
        $turnEndEvent->elapsedMs = 1200;
        $turnEndEvent->setPayloadArray(['outcome' => AIConversationTurnEvent::OUTCOME_STOPPED_BY_OWNER]);
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(1, 0, 'Do the long thing'),
            $this->buildAssistantText(2, 1, 'I stopped here at your request.'),
        ];
        $traceService->fixtureTurnEvents = [$turnEndEvent];

        $turn = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of())->getElements()[0];

        self::assertSame(AIConversationTurnEvent::OUTCOME_STOPPED_BY_OWNER, $turn->outcome);
        self::assertTrue($turn->isStoppedByOwner);
        self::assertNull($turn->answerMessages[0]->signalSource);
    }

    public function testAPreloadStepOfALaterWindowHasTheIdItHasInAReadFromTheFirstTurn(): void
    {
        // the rows of the first turn hold no loaded set (the turn made no model call that recorded one)
        $firstTurnAnswer = $this->buildAssistantText(2, 1, 'Hello');
        $secondTurnCall = $this->buildAssistantText(4, 3, 'Working on it');
        $secondTurnCall->loadedCapabilities = LoadedCapabilities::fromCanonicalEntries([
            ['name' => 'Core.Basics', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 300, 'isAlwaysLoaded' => true, 'source' => LoadedCapability::SOURCE_STRUCTURAL],
        ]);
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(1, 0, 'Hi'),
            $firstTurnAnswer,
            $this->buildOwnerMessage(3, 2, 'Now work'),
            $secondTurnCall,
        ];
        $conversation = $this->buildConversation();
        $debugLevel = AgentTraceOptions::DETAIL_LEVEL_DEBUG;

        $stepIdsByReadMode = [
            'from the first turn' => $this->stepIdsOfTurn($traceService->buildTurnTraces($conversation, AgentTraceOptions::of($debugLevel)), 2),
            'the newest turn alone' => $this->stepIdsOfTurn($traceService->buildTurnTraces($conversation, AgentTraceOptions::of($debugLevel, limit: 1)), 2),
            'a page from the second turn' => $this->stepIdsOfTurn($traceService->buildTurnTraces($conversation, AgentTraceOptions::of($debugLevel, fromTurnNumber: 2)), 2),
            'a follow-up read' => $this->stepIdsOfTurn($traceService->buildTurnTraces($conversation, AgentTraceOptions::of($debugLevel, afterMessageIndex: 2)), 2),
        ];

        foreach ($stepIdsByReadMode as $readMode => $stepIds) {
            self::assertContains('m4.preload', $stepIds, $readMode);
            self::assertSame($stepIdsByReadMode['from the first turn'], $stepIds, $readMode . ': the steps of a turn do not depend on the window it is read in');
        }
        self::assertNotContains(
            'm4.preload',
            $this->stepIdsOfTurn($traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS)), 2),
            'a preload step is a DEBUG step: the STEPS level holds none in any read mode'
        );
    }

    /**
     * @param AgentTurnTraces $agentTurnTraces
     * @return int[]
     */
    protected function turnNumbersOf(AgentTurnTraces $agentTurnTraces): array
    {
        return array_map(static fn (AgentTurnTrace $turn): int => $turn->turnNumber, $agentTurnTraces->getElements());
    }

    /**
     * @param AgentTurnTraces $agentTurnTraces
     * @param int $turnNumber
     * @return string[]
     */
    protected function stepIdsOfTurn(AgentTurnTraces $agentTurnTraces, int $turnNumber): array
    {
        $turn = $agentTurnTraces->findTurnByNumber($turnNumber);
        self::assertNotNull($turn);
        return array_map(static fn (AgentTraceStep $step): string => (string)$step->stepId, $turn->steps->getElements());
    }

    protected function buildTraceServiceWithThreeTurns(): AgentConversationTraceServiceWithFixtureReads
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(1, 0, 'One'),
            $this->buildAssistantText(2, 1, 'Answer one'),
            $this->buildOwnerMessage(3, 2, 'Two'),
            $this->buildAssistantText(4, 3, 'Answer two'),
            $this->buildOwnerMessage(5, 4, 'Three'),
            $this->buildAssistantText(6, 5, 'Answer three'),
        ];
        return $traceService;
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = new AIConversation();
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

    protected function buildAssistantText(int $id, int $index, string $text): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->status = AIConversationMessage::STATUS_COMPLETED;
        $message->message = $text;
        $message->inputTokens = 100;
        $message->outputTokens = 20;
        return $message;
    }

    protected function buildToolCallMessage(int $id, int $index, string $toolName): AIConversationMessage
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_' . $id;
        $toolCall->name = $toolName;
        $toolCall->arguments = [];
        $toolCall->result = 'done';
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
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
