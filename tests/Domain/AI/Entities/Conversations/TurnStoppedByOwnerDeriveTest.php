<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The transcript a stopped turn leaves behind ({@see AIConversationRunClaimsService::stopLiveTurn()}) on both turn
 * derivations: with the stop's final row at the tail no turn is owed — whatever the stopped turn left below it — and
 * the tool call that had no outcome answers the model with the stop's result. The owner's next message owes a turn.
 */
class TurnStoppedByOwnerDeriveTest extends UnitTestCase
{
    /**
     * The rows of a turn the owner stopped mid-way: the owner's text, a call the stop ended, a click of the owner and
     * a run end of a sub-agent the turn never read (the click still waits, the run end is marked read), the final row.
     */
    protected function buildStoppedConversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();
        $conversation->appendMessage(new AIConversationMessage(), AIConversationMessage::MESSAGE_TEXT, 'send the three letters', AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $stoppedCallMessage = $conversation->appendMessage(new AIConversationMessage(), AIConversationMessage::MESSAGE_TOOL_CALL, '', AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT);
        $stoppedCall = new ToolCall();
        $stoppedCall->toolCallId = 'call_b';
        $stoppedCall->name = 'send_letter';
        $stoppedCall->status = AIConversationMessage::STATUS_CANCELLED;
        $stoppedCall->result = AIConversationRunClaimsService::STOPPED_TOOL_CALL_RESULT;
        $stoppedCallMessage->toolCall = $stoppedCall;
        $waitingClick = $conversation->appendMessage(
            new AIConversationMessage(),
            AIConversationMessage::MESSAGE_SIGNAL,
            'the owner chose "later"',
            AIConversationMessage::ROLE_SYSTEM,
            AIConversationMessage::AUTHOR_USER,
            signalSource: AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK
        );
        $waitingClick->status = AIConversationMessage::STATUS_PENDING;
        $readRunEnd = $conversation->appendMessage(
            new AIConversationMessage(),
            AIConversationMessage::MESSAGE_SIGNAL,
            'sub-agent 1 ended',
            AIConversationMessage::ROLE_SYSTEM,
            AIConversationMessage::AUTHOR_AGENT,
            signalSource: AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED
        );
        $readRunEnd->status = AIConversationMessage::STATUS_COMPLETED;
        $conversation->appendMessage(
            new AIConversationMessage(),
            AIConversationMessage::MESSAGE_TEXT,
            AIConversationRunClaimsService::STOPPED_BY_OWNER_REPLY,
            AIConversationMessage::ROLE_ASSISTANT,
            AIConversationMessage::AUTHOR_ASSISTANT
        );
        return $conversation;
    }

    public function testAStoppedTurnOwesNoTurn(): void
    {
        $conversation = $this->buildStoppedConversation();

        self::assertFalse($conversation->hasUnansweredInboundMessage(), 'the resume derive finds no work');
        self::assertTrue($conversation->lastWireMessageIsFinalAssistantText(), 'the recovery passes read an ended turn');
        self::assertFalse($conversation->messages->last()->isStatusOnlyAnnouncementLine(), 'the final row is an answer, not a status line');
    }

    public function testTheCallTheStopEndedAnswersTheModelWithTheStopsResult(): void
    {
        $conversation = $this->buildStoppedConversation();
        $stoppedCall = $conversation->messages->getElements()[1]->toolCall;

        self::assertTrue($stoppedCall->isResolved());
        self::assertSame(AIConversationRunClaimsService::STOPPED_TOOL_CALL_RESULT, $stoppedCall->toOpenAiToolResultArray()['content']);
    }

    public function testTheOwnersNextMessageOwesATurn(): void
    {
        $conversation = $this->buildStoppedConversation();
        $conversation->appendMessage(new AIConversationMessage(), AIConversationMessage::MESSAGE_TEXT, 'send only the first one', AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);

        self::assertTrue($conversation->hasUnansweredInboundMessage());
        self::assertFalse($conversation->lastWireMessageIsFinalAssistantText());
    }
}
