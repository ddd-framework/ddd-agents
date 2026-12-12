<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\RunReports;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRunReport;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The template report of a run a safety brake (the step or the cost budget) stopped: while the plan owes items it is
 * the pause report with "reply continue"; once the plan written in this turn owes nothing it is the closing message —
 * no "paused", no "continue", the blocked items named, the row handing the turn to the owner. A plan of an earlier
 * request and an error stop keep the report with its reason.
 */
class AgentRunReportClosingMessageTest extends UnitTestCase
{
    /** The index of the owner message that opened the current turn in {@see conversationWithPlan()}. */
    protected const int CURRENT_TURN_INITIATOR_INDEX = 4;

    public function testAPlanWithEveryItemDoneGetsTheClosingMessageWithoutContinue(): void
    {
        $agentRunReport = AgentRunReport::composeFromConversation($this->conversationWithPlan([
            ['text' => 'Find the files', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE],
            ['text' => 'Show the files', 'key' => '2', 'status' => TaskPlanItem::STATUS_DONE],
        ]), AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);

        self::assertTrue($agentRunReport->endsWithoutOwedWork());
        self::assertTrue($agentRunReport->deliversClosingMessage());
        $messageText = $agentRunReport->toChatMessageText();
        self::assertSame("The task is done.\n\nDone: 2 of 2 steps.", $messageText);
        self::assertStringNotContainsString('continue', $messageText);
        self::assertStringNotContainsString('paused', $messageText);
        self::assertSame(AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT_WITH_QUESTION, $agentRunReport->getChatMessageSignalSource());
    }

    public function testThePauseReportIsWrittenInTheReplyLanguageOfTheTurn(): void
    {
        $conversation = $this->conversationWithPlan(null);
        $replyLanguageDecision = new \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecision();
        $replyLanguageDecision->languageCode = 'de';
        $replyLanguageDecision->decidedBy = \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecision::DECIDED_BY_ANCHOR;
        $replyLanguageDecision->ownerMessageIndex = self::CURRENT_TURN_INITIATOR_INDEX;
        $conversation->agentWorkingState->replyLanguageDecision = $replyLanguageDecision;

        $agentRunReport = AgentRunReport::composeFromConversation($conversation, AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);

        // the owner wrote German: the pause text goes through the translation in German, not the configured language
        self::assertSame('de', $agentRunReport->languageCode);
    }

    public function testTheCostBudgetIsASafetyBrakeToo(): void
    {
        $agentRunReport = AgentRunReport::composeFromConversation($this->conversationWithPlan([
            ['text' => 'Find the files', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE],
        ]), AgentRunReport::STOP_REASON_COST_BUDGET_USED_UP);

        self::assertSame("The task is done.\n\nDone: 1 of 1 step.", $agentRunReport->toChatMessageText());
    }

    public function testAPlanWhoseRestIsBlockedNamesTheBlockedItemsAndDoesNotAskToContinue(): void
    {
        $agentRunReport = AgentRunReport::composeFromConversation($this->conversationWithPlan([
            ['text' => 'Find the files', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE],
            ['text' => 'Send the mail', 'key' => '2', 'status' => TaskPlanItem::STATUS_BLOCKED, 'statusNote' => 'no mail connection', 'requiresUserAction' => true],
        ]), AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);

        $messageText = $agentRunReport->toChatMessageText();
        self::assertSame(
            "The task is done as far as I could take it.\n\nDone: 1 of 2 steps.\n\nBlocked: no mail connection (needs your action to unblock).",
            $messageText
        );
        self::assertStringNotContainsString('continue', $messageText);
    }

    public function testAnAllBlockedPlanSaysNothingCouldBeDoneWithTheReasonsAndNoZeroCount(): void
    {
        $agentRunReport = AgentRunReport::composeFromConversation($this->conversationWithPlan([
            ['text' => 'Send the mail', 'key' => '1', 'status' => TaskPlanItem::STATUS_BLOCKED, 'statusNote' => 'no mail connection', 'requiresUserAction' => true],
            ['text' => 'Post the note', 'key' => '2', 'status' => TaskPlanItem::STATUS_BLOCKED, 'statusNote' => 'the board is read-only'],
        ]), AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);

        self::assertSame(
            "Nothing of the plan could be done.\n\nBlocked: no mail connection (needs your action to unblock) | the board is read-only.",
            $agentRunReport->toChatMessageText()
        );
    }

    public function testAnAllNotApplicablePlanDoesNotSayDone(): void
    {
        $agentRunReport = AgentRunReport::composeFromConversation($this->conversationWithPlan([
            ['text' => 'Check the shop', 'key' => '1', 'status' => TaskPlanItem::STATUS_NOT_APPLICABLE, 'statusNote' => 'no shop in this space'],
        ]), AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);

        $messageText = $agentRunReport->toChatMessageText();
        self::assertStringStartsWith('Nothing of the plan could be done.', $messageText);
        self::assertStringContainsString('no shop in this space', $messageText);
        self::assertStringNotContainsString('Done:', $messageText);
        self::assertStringNotContainsString('The task is done', $messageText);
    }

    public function testAnItemOpenOnlyOnTheOwnersWidgetAnswerSaysItWaitsAndIsNotCountedAsDone(): void
    {
        $conversation = $this->conversationWithPlan([
            ['text' => 'Find the files', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE],
            ['text' => 'Offer the export', 'key' => '2', 'status' => TaskPlanItem::STATUS_OPEN, 'offerRenderedAtMessageIndex' => 6],
        ]);
        $conversation->getTaskPlan()->items->getElements()[1]->doneRequiresWidgetAnswered = true;

        $agentRunReport = AgentRunReport::composeFromConversation($conversation, AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);

        self::assertTrue($agentRunReport->deliversClosingMessage(), 'the item awaiting the owner is not owed by the agent');
        $messageText = $agentRunReport->toChatMessageText();
        self::assertSame("I am waiting for your answer above.\n\nDone: 1 of 2 steps.", $messageText);
        self::assertStringNotContainsString('continue', $messageText);
        self::assertStringNotContainsString('The task is done', $messageText);
    }

    public function testAFinishedPlanOfAnEarlierRequestKeepsThePauseReport(): void
    {
        $agentRunReport = AgentRunReport::composeFromConversation($this->conversationWithPlan([
            ['text' => 'Find the files', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE],
        ], planUpdatedAtTurnInitiatorIndex: 0), AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);

        self::assertTrue($agentRunReport->endsWithoutOwedWork());
        self::assertFalse($agentRunReport->deliversClosingMessage(), 'the plan belongs to the earlier request');
        $messageText = $agentRunReport->toChatMessageText();
        self::assertStringStartsWith('I paused here: ' . AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP, $messageText);
        self::assertSame(AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT, $agentRunReport->getChatMessageSignalSource());
    }

    public function testAnErrorStopOnAFinishedPlanKeepsItsReason(): void
    {
        foreach ([
            AgentRunReport::STOP_REASON_AI_SERVICE_ERROR,
            AgentRunReport::STOP_REASON_MONTHLY_AI_BUDGET_USED_UP,
            AgentRunReport::STOP_REASON_RUN_ENDED_UNEXPECTEDLY,
            AgentRunReport::STOP_REASON_NO_PROGRESS_ON_REQUEST,
            AgentRunReport::STOP_REASON_MODEL_GAVE_NO_ANSWER,
            AgentRunReport::STOP_REASON_REPEATED_STEP_WITHOUT_PROGRESS,
        ] as $errorStopReason) {
            $agentRunReport = AgentRunReport::composeFromConversation($this->conversationWithPlan([
                ['text' => 'Find the files', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE],
            ]), $errorStopReason);

            self::assertFalse($agentRunReport->deliversClosingMessage(), $errorStopReason);
            self::assertStringStartsWith('I paused here: ' . $errorStopReason, $agentRunReport->toChatMessageText());
            self::assertSame(AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT, $agentRunReport->getChatMessageSignalSource());
        }
    }

    public function testAPlanWithAnOpenItemKeepsThePauseReportAndTheContinueInvitation(): void
    {
        $agentRunReport = AgentRunReport::composeFromConversation($this->conversationWithPlan([
            ['text' => 'Find the files', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE],
            ['text' => 'Show the files', 'key' => '2', 'status' => TaskPlanItem::STATUS_OPEN],
        ]), AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);

        self::assertFalse($agentRunReport->endsWithoutOwedWork());
        $messageText = $agentRunReport->toChatMessageText();
        self::assertStringStartsWith('I paused here: ' . AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP, $messageText);
        self::assertStringEndsWith('Just reply "continue" and I will pick up exactly where I stopped.', $messageText);
    }

    public function testAConversationWithoutAPlanKeepsThePauseReport(): void
    {
        $agentRunReport = AgentRunReport::composeFromConversation($this->conversationWithPlan(null), AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);

        self::assertFalse($agentRunReport->endsWithoutOwedWork(), 'without a plan whether work remains is unknown');
        self::assertStringEndsWith('Just reply "continue" and I will pick up exactly where I stopped.', $agentRunReport->toChatMessageText());
    }

    /**
     * A conversation with an earlier owner request (index 0) and the current one ({@see CURRENT_TURN_INITIATOR_INDEX});
     * the plan was written under `$planUpdatedAtTurnInitiatorIndex` (default: the current turn).
     *
     * @param array<int, array<string, mixed>>|null $planItems
     */
    protected function conversationWithPlan(?array $planItems, int $planUpdatedAtTurnInitiatorIndex = self::CURRENT_TURN_INITIATOR_INDEX): AIConversation
    {
        /** @var AIConversation $conversation */
        $conversation = self::instantiateWithoutConstructor(AIConversation::class);
        $conversation->messages = new AIConversationMessages();
        foreach ([0, self::CURRENT_TURN_INITIATOR_INDEX] as $ownerMessageIndex) {
            $ownerMessage = new AIConversationMessage();
            $ownerMessage->indexInConversation = $ownerMessageIndex;
            $ownerMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
            $ownerMessage->role = AIConversationMessage::ROLE_USER;
            $ownerMessage->authorType = AIConversationMessage::AUTHOR_USER;
            $ownerMessage->message = 'Please do it.';
            $conversation->messages->add($ownerMessage);
        }
        $agentWorkingState = new AgentWorkingState();
        if ($planItems !== null) {
            $agentWorkingState->taskPlan = TaskPlan::fromRepositoryArray([
                'items' => $planItems,
                'highestItemKeyNumber' => count($planItems),
                'updatedAtTurnInitiatorMessageIndex' => $planUpdatedAtTurnInitiatorIndex,
            ]);
        }
        $conversation->agentWorkingState = $agentWorkingState;
        return $conversation;
    }
}
