<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\RunReports;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRunReport;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The template report of a run the step budget (or another brake) stopped: while the plan owes items it is the pause
 * report with "reply continue"; once the plan owes nothing (every item done, or the rest blocked) it is the closing
 * message — no "paused", no "continue", the blocked items named.
 */
class AgentRunReportClosingMessageTest extends UnitTestCase
{
    public function testAPlanWithEveryItemDoneGetsTheClosingMessageWithoutContinue(): void
    {
        $agentRunReport = AgentRunReport::composeFromConversation($this->conversationWithPlan([
            ['text' => 'Find the files', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE],
            ['text' => 'Show the files', 'key' => '2', 'status' => TaskPlanItem::STATUS_DONE],
        ]), AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);

        self::assertTrue($agentRunReport->endsWithoutOwedWork());
        $messageText = $agentRunReport->toChatMessageText();
        self::assertSame("The task is done.\n\nDone: 2 of 2 steps.", $messageText);
        self::assertStringNotContainsString('continue', $messageText);
        self::assertStringNotContainsString('paused', $messageText);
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

    /** @param array<int, array<string, mixed>>|null $planItems */
    protected function conversationWithPlan(?array $planItems): AIConversation
    {
        /** @var AIConversation $conversation */
        $conversation = self::instantiateWithoutConstructor(AIConversation::class);
        $conversation->messages = new AIConversationMessages();
        $agentWorkingState = new AgentWorkingState();
        if ($planItems !== null) {
            $agentWorkingState->taskPlan = TaskPlan::fromRepositoryArray(['items' => $planItems, 'highestItemKeyNumber' => count($planItems)]);
        }
        $conversation->agentWorkingState = $agentWorkingState;
        return $conversation;
    }
}
