<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\WorkingContexts;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;

/**
 * The WORKING CONTEXT of a conversation as one use sees it NOW
 * ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService::findWorkingContextOfConversationId()}): the
 * application's space a conversation of the owner's personal space refers to, after the owner's access to it was
 * checked. Built for every use, never stored, never cached.
 *
 * - `NONE`: the conversation names no working context (or the feature is off): nothing is shown, nothing defaults.
 * - `AVAILABLE`: the owner may use the space now; {@see $agentSpace} is the space (tools default to it, the model reads
 *   its label).
 * - `UNAVAILABLE`: the conversation names one, but it may not be used now (no access, gone, anchored, or the
 *   conversation is no longer in its owner's personal space): no default, and the model is told it is unavailable.
 */
class AgentWorkingContext extends ValueObject
{
    public const string STATUS_NONE = 'NONE';

    public const string STATUS_AVAILABLE = 'AVAILABLE';

    public const string STATUS_UNAVAILABLE = 'UNAVAILABLE';

    /** @var string Whether a working context is named and may be used now ({@see self::STATUS_NONE} and its siblings) */
    public string $status = self::STATUS_NONE;

    /** @var int|null The id of the space the conversation names as its working context (also when unavailable) */
    public ?int $agentSpaceId = null;

    /** @var AgentSpace|null The space, only when it is available; read past the rights after the access check */
    #[HideProperty]
    public ?AgentSpace $agentSpace = null;

    public static function none(): static
    {
        return new static();
    }

    public static function available(AgentSpace $agentSpace): static
    {
        $agentWorkingContext = new static();
        $agentWorkingContext->status = static::STATUS_AVAILABLE;
        $agentWorkingContext->agentSpaceId = isset($agentSpace->id) ? (int)$agentSpace->id : null;
        $agentWorkingContext->agentSpace = $agentSpace;
        return $agentWorkingContext;
    }

    public static function unavailable(int $agentSpaceId): static
    {
        $agentWorkingContext = new static();
        $agentWorkingContext->status = static::STATUS_UNAVAILABLE;
        $agentWorkingContext->agentSpaceId = $agentSpaceId;
        return $agentWorkingContext;
    }

    /** Whether the working context may be used now (a tool defaults to it, the model reads it) */
    public function isAvailable(): bool
    {
        return $this->status === static::STATUS_AVAILABLE && $this->agentSpace !== null;
    }

    /** Whether the conversation names a working context that may not be used now */
    public function isUnavailable(): bool
    {
        return $this->status === static::STATUS_UNAVAILABLE;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->status . ':' . ($this->agentSpaceId ?? ''));
    }
}
