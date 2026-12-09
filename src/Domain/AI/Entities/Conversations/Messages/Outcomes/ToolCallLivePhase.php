<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The phase a running tool call is in right now, by the provider's call id
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallLivePhasesService}).
 *
 * @phpstan-consistent-constructor
 */
class ToolCallLivePhase extends ValueObject
{
    /** @var string The provider's id of the call */
    public string $toolCallId = '';

    public ToolCallPhase $phase;

    public static function of(string $toolCallId, ToolCallPhase $toolCallPhase): static
    {
        $toolCallLivePhase = new static();
        $toolCallLivePhase->toolCallId = $toolCallId;
        $toolCallLivePhase->phase = $toolCallPhase;
        return $toolCallLivePhase;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->toolCallId);
    }
}
