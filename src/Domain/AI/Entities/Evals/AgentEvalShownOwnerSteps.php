<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Widgets\ShownConversationWidgets;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The steps shown in a conversation with their run button ({@see AgentEvalShownOwnerStep}), the newest first: every
 * widget bound to a stored step ({@see \DDD\Domain\AI\Entities\Conversations\Widgets\OwnerStepBoundConversationWidget}),
 * the generic step confirmation and the proposals alike.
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
     * The steps shown in these rows, the newest first (by the position of the row that shows them); a widget that
     * carries no stored step with its hash ({@see AgentEvalShownOwnerStep::fromWidgetBlock()}) is left out, a step shown
     * twice counts once (its newest showing).
     *
     * @param AIConversationMessages $messages
     * @return static
     */
    public static function fromMessagesNewestFirst(AIConversationMessages $messages): static
    {
        $shownOwnerSteps = [];
        foreach (ShownConversationWidgets::buildFor($messages)->getElements() as $shownConversationWidget) {
            $shownOwnerStep = $shownConversationWidget->widgetBlock !== null
                ? AgentEvalShownOwnerStep::fromWidgetBlock($shownConversationWidget->widgetBlock, $shownConversationWidget->hostIndexInConversation)
                : null;
            if ($shownOwnerStep !== null) {
                $shownOwnerSteps[] = $shownOwnerStep;
            }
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
