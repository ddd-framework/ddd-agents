<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * The owner's confirmation of ONE step in the chat: written by the consent step of
 * a tool when the owner must confirm it, never by the model ({@see IS_WRITTEN_BY_TOOLS_ONLY}). It carries only the
 * stored step and its hash; the frontend reads what it shows from the stored row
 * (`GET …/{aiConversationId}/stepConfirmations/{stepConfirmationId}`) and runs it with the hash it was given
 * (`POST …/execute`). Buttons: run ("Ausführen") and discard.
 */
class OwnerStepConfirmationConversationWidget extends ConversationWidget implements OwnerStepBoundConversationWidget
{
    public const string WIDGET_TYPE = 'OwnerStepConfirmation';

    public const string SUMMARY = 'The owner\'s confirmation of one exact step a tool was asked to take: what it does and what follows — run it or discard it.';

    public const string WHEN_TO_USE = 'Written by the consent step of a tool only, when the owner must confirm that step; it runs as stored once the owner clicks it.';

    public const string OWNER_CONTROL = 'buttons (run, discard)';

    public const bool IS_WRITTEN_BY_TOOLS_ONLY = true;

    /** @var int The stored step */
    public int $stepConfirmationId = 0;

    /** @var string The hash of the stored step the click sends back */
    public string $contentHash = '';

    public static function forStep(int $stepConfirmationId, string $contentHash): static
    {
        $ownerStepConfirmationWidget = new static();
        $ownerStepConfirmationWidget->stepConfirmationId = $stepConfirmationId;
        $ownerStepConfirmationWidget->contentHash = $contentHash;
        return $ownerStepConfirmationWidget;
    }

    public function findOwnerStepConfirmationId(): ?int
    {
        return $this->stepConfirmationId > 0 && $this->contentHash !== '' ? $this->stepConfirmationId : null;
    }

    public function findOwnerStepContentHash(): ?string
    {
        return $this->findOwnerStepConfirmationId() !== null ? $this->contentHash : null;
    }

    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields([
            'stepConfirmationId' => $this->stepConfirmationId,
            'contentHash' => $this->contentHash,
        ]);
    }
}
