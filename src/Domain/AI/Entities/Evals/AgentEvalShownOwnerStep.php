<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Conversations\Widgets\OwnerStepBoundConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlock;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One step the owner sees in the chat with its run button: a widget bound to a stored step
 * ({@see OwnerStepBoundConversationWidget}: OwnerStepConfirmation or a proposal such as MailDraftPreview,
 * ContactChangeProposal, CalendarEventProposal) the consent step of a tool wrote into the conversation, with its stored
 * step and the hash the click sends back, as the frontend reads it.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalShownOwnerStep extends ValueObject
{
    /** @var int The stored step (AgentStepConfirmation) */
    public int $stepConfirmationId = 0;

    /** @var string The hash of the stored step the click sends back */
    public string $contentHash = '';

    /** @var int|null The position of the row that shows the widget */
    public ?int $hostIndexInConversation = null;

    /** @var string|null The wire name of the widget that shows the step */
    public ?string $widgetType = null;

    /**
     * The step a widget block shows with its Run and Discard buttons, read through the widget's class: any class that
     * implements {@see OwnerStepBoundConversationWidget} and names a stored step with its hash; null for every other
     * block (another widget, a proposal bound to an approval request, a state without buttons).
     */
    public static function fromWidgetBlock(WidgetBlock $widgetBlock, ?int $hostIndexInConversation): ?static
    {
        $conversationWidget = $widgetBlock->buildWidget();
        if (!$conversationWidget instanceof OwnerStepBoundConversationWidget) {
            return null;
        }
        $stepConfirmationId = $conversationWidget->findOwnerStepConfirmationId();
        $contentHash = $conversationWidget->findOwnerStepContentHash();
        if ($stepConfirmationId === null || $stepConfirmationId < 1 || $contentHash === null || $contentHash === '') {
            return null;
        }
        $agentEvalShownOwnerStep = static::forWidget($stepConfirmationId, $contentHash, $hostIndexInConversation);
        $agentEvalShownOwnerStep->widgetType = $conversationWidget::WIDGET_TYPE;
        return $agentEvalShownOwnerStep;
    }

    public static function forWidget(int $stepConfirmationId, string $contentHash, ?int $hostIndexInConversation): static
    {
        $agentEvalShownOwnerStep = static::newInstance();
        $agentEvalShownOwnerStep->stepConfirmationId = $stepConfirmationId;
        $agentEvalShownOwnerStep->contentHash = $contentHash;
        $agentEvalShownOwnerStep->hostIndexInConversation = $hostIndexInConversation;
        return $agentEvalShownOwnerStep;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->stepConfirmationId);
    }
}
