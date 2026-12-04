<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ScheduleOrderApprovalConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A widget only a tool writes cannot come into a stored row through a ComposedView: the model's `Widget` node of such
 * a widget is lifted out of the view like every node the tree does not embed, and the removal of tool-only blocks runs
 * after that lift ({@see AIConversationMessagesService::prepareRowTextOfRunBeforePersist()}). A node of another widget
 * is still lifted into a block of its own.
 */
class ToolOnlyWidgetInsideComposedViewTest extends UnitTestCase
{
    public function testAToolOnlyWidgetNodeOfTheModelIsGoneAndAnotherWidgetNodeIsStillLifted(): void
    {
        $approvalBlock = ScheduleOrderApprovalConversationWidget::forDraft(501, str_repeat('a', 64))->buildWidgetBlock();
        $approvalFields = WidgetBlocks::fromMarkdown($approvalBlock)->getElements()[0]->getFieldsAsArray();
        unset($approvalFields['type']);
        $treeJson = json_encode([
            'type' => 'ComposedView',
            'title' => 'Deine Aufgabe',
            'view' => ['type' => 'Stack', 'children' => [
                ['type' => 'Text', 'text' => 'Bitte bestätige.'],
                ['type' => 'Widget', 'widget' => ScheduleOrderApprovalConversationWidget::WIDGET_TYPE, 'fields' => $approvalFields],
                ['type' => 'Widget', 'widget' => 'QuickReplies', 'fields' => ['options' => ['Ja', 'Nein']]],
            ]],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $message = static::buildModelMessage("Hier:\n\n```widget\n" . $treeJson . "\n```");

        (new AIConversationMessagesService())->prepareRowTextOfRunBeforePersist($message);

        $storedText = (string)$message->message;
        self::assertStringNotContainsString(ScheduleOrderApprovalConversationWidget::WIDGET_TYPE, $storedText, 'the lifted tool-only widget is removed');
        $topLevelTypes = array_map(static fn($widgetBlock) => $widgetBlock->getFieldsAsArray()['type'] ?? null, WidgetBlocks::fromMarkdown($storedText)->getElements());
        self::assertContains('QuickReplies', $topLevelTypes, 'another widget node is still lifted into a block of its own');
        self::assertContains('ComposedView', $topLevelTypes, 'the view with its text stays');
    }

    protected static function buildModelMessage(string $text): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->message = $text;
        return $message;
    }
}
