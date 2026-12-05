<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Widgets\OwnerStepConfirmationConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ShownConversationWidgets;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The steps shown in a conversation with their run button ({@see AgentEvalShownOwnerStep}), the newest first.
 *
 * @property AgentEvalShownOwnerStep[] $elements
 * @method AgentEvalShownOwnerStep[] getElements()
 * @method AgentEvalShownOwnerStep|null first()
 * @method AgentEvalShownOwnerStep|null getByUniqueKey(string $uniqueKey)
 * @phpstan-consistent-constructor
 */
class AgentEvalShownOwnerSteps extends ObjectSet
{
    /**
     * The steps shown in these rows, the newest first (by the position of the row that shows them); a widget without
     * a step id or hash is left out, a step shown twice counts once (its newest showing).
     *
     * @param AIConversationMessages $messages
     * @return static
     */
    public static function fromMessagesNewestFirst(AIConversationMessages $messages): static
    {
        $shownOwnerSteps = [];
        foreach (ShownConversationWidgets::buildFor($messages)->getElements() as $shownConversationWidget) {
            if ($shownConversationWidget->widgetType !== OwnerStepConfirmationConversationWidget::WIDGET_TYPE) {
                continue;
            }
            $widgetFields = $shownConversationWidget->widgetBlock?->getFieldsAsArray() ?? [];
            $stepConfirmationId = is_numeric($widgetFields['stepConfirmationId'] ?? null) ? (int)$widgetFields['stepConfirmationId'] : 0;
            $contentHash = is_string($widgetFields['contentHash'] ?? null) ? $widgetFields['contentHash'] : '';
            if ($stepConfirmationId < 1 || $contentHash === '') {
                continue;
            }
            $shownOwnerSteps[] = AgentEvalShownOwnerStep::forWidget($stepConfirmationId, $contentHash, $shownConversationWidget->hostIndexInConversation);
        }
        usort(
            $shownOwnerSteps,
            static fn (AgentEvalShownOwnerStep $first, AgentEvalShownOwnerStep $second): int => ($second->hostIndexInConversation ?? PHP_INT_MIN) <=> ($first->hostIndexInConversation ?? PHP_INT_MIN)
        );
        $agentEvalShownOwnerSteps = static::newInstance();
        foreach ($shownOwnerSteps as $shownOwnerStep) {
            if ($agentEvalShownOwnerSteps->getByUniqueKey($shownOwnerStep->uniqueKey()) === null) {
                $agentEvalShownOwnerSteps->add($shownOwnerStep);
            }
        }
        return $agentEvalShownOwnerSteps;
    }
}
