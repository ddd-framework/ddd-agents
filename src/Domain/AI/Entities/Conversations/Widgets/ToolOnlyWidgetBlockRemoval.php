<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * The replacement of {@see WidgetBlocks::buildMarkdownWithBlocksReplaced()} that removes every block of a widget only a
 * tool writes ({@see ConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY}) and keeps every other block.
 */
class ToolOnlyWidgetBlockRemoval
{
    public function __invoke(WidgetBlock $widgetBlock): ?string
    {
        $widgetClass = $widgetBlock->getWidgetClass();
        if ($widgetClass !== null && is_subclass_of($widgetClass, ConversationWidget::class) && $widgetClass::IS_WRITTEN_BY_TOOLS_ONLY) {
            return '';
        }
        return null;
    }
}
