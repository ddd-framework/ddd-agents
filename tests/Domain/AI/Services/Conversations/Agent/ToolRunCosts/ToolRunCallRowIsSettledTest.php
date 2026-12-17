<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolRunCosts;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Purposes\BackgroundMechanicalOperationPurpose;
use PHPUnit\Framework\TestCase;

/**
 * The tool-call row a tool run writes records a call that already ran: it carries the call's outcome, never PENDING
 * (a PENDING row showed as a queued helper step and kept the owner's turn running after the helper had ended).
 */
class ToolRunCallRowIsSettledTest extends TestCase
{
    public function testAFailedToolRunLeavesItsCallRowFailed(): void
    {
        $pricedToolRunService = new PricedToolRunServiceDouble();
        $pricedToolRunService->failingTries = 1;
        $childConversation = $this->buildToolRunChild();

        $runState = $pricedToolRunService->runToolRunChildTurn(new AgentRun(), $childConversation);

        self::assertSame(AIConversationRunState::FAILED, $runState);
        $toolCallRows = $childConversation->messages->buildToolCallHistory()->getToolCallRows();
        self::assertCount(1, $toolCallRows);
        foreach ($childConversation->messages->getElements() as $message) {
            if (($message->messageType ?? null) === AIConversationMessage::MESSAGE_TOOL_CALL) {
                self::assertSame(AIConversationMessage::STATUS_FAILED, $message->toolCall->status, 'no queued row is left');
            }
        }
    }

    public function testACompletedToolRunLeavesItsCallRowCompleted(): void
    {
        $pricedToolRunService = new PricedToolRunServiceDouble();
        $childConversation = $this->buildToolRunChild();

        $runState = $pricedToolRunService->runToolRunChildTurn(new AgentRun(), $childConversation);

        self::assertSame(AIConversationRunState::COMPLETED, $runState);
        $settledStatuses = [];
        foreach ($childConversation->messages->getElements() as $message) {
            if (($message->messageType ?? null) === AIConversationMessage::MESSAGE_TOOL_CALL) {
                $settledStatuses[] = $message->toolCall->status;
            }
        }
        self::assertSame([AIConversationMessage::STATUS_COMPLETED], $settledStatuses);
    }

    protected function buildToolRunChild(): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->messages = AIConversationMessages::newInstance();
        $conversation->appendMessage(
            AIConversationMessage::newInstance(),
            AIConversationMessage::MESSAGE_TEXT,
            BackgroundMechanicalOperationPurpose::buildOperationSeedText(
                BackgroundMechanicalOperationPurpose::OPERATION_EXECUTE_TOOL,
                'getWebPageAsMarkdown',
                ['url' => 'https://example.com/']
            ),
            AIConversationMessage::ROLE_USER,
            AIConversationMessage::AUTHOR_USER
        );
        return $conversation;
    }
}
