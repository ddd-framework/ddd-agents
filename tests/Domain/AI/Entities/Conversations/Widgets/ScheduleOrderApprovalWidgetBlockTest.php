<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ScheduleOrderApprovalConversationWidget;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The approval widget of a scheduled task is written by the task tools only: a block of it in the model's own text
 * (an old hash copied from the history, a forged one) is removed before the row is stored; every other block stays,
 * and a tool's own row keeps its widget.
 */
class ScheduleOrderApprovalWidgetBlockTest extends UnitTestCase
{
    public function testABlockTheModelWroteIsRemovedAndOtherBlocksStay(): void
    {
        $forgedBlock = ScheduleOrderApprovalConversationWidget::forDraft(501, str_repeat('a', 64))->buildWidgetBlock();
        $otherBlock = "```widget\n{\"type\":\"QuickReplies\",\"options\":[\"Ja\",\"Nein\"]}\n```";
        $message = static::buildMessage(AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_AGENT, "Bitte bestätige:\n\n" . $forgedBlock . "\n\n" . $otherBlock);

        (new AIConversationMessagesService())->removeToolOnlyWidgetBlocksFromModelText($message);

        self::assertStringNotContainsString('ScheduleOrderApproval', (string)$message->message);
        self::assertStringContainsString('QuickReplies', (string)$message->message);
        self::assertStringContainsString('Bitte bestätige:', (string)$message->message);
    }

    public function testTheRowOfAToolKeepsItsWidget(): void
    {
        $toolBlock = ScheduleOrderApprovalConversationWidget::forDraft(501, str_repeat('b', 64))->buildWidgetBlock();
        $message = static::buildMessage(AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_TOOL, $toolBlock);

        (new AIConversationMessagesService())->removeToolOnlyWidgetBlocksFromModelText($message);

        self::assertSame($toolBlock, $message->message);
    }

    protected static function buildMessage(string $role, string $authorType, string $text): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->role = $role;
        $message->authorType = $authorType;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->message = $text;
        return $message;
    }
}
