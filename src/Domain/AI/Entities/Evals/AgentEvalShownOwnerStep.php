<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One step the owner sees in the chat with its run button: an OwnerStepConfirmation widget the consent step of a tool
 * wrote into the conversation, with its stored step and the hash the click sends back, as the frontend reads it.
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
