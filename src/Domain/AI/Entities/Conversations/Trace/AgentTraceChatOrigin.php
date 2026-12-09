<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Where the request of one round came from when the agent runs in a chat channel: who wrote it, in which channel and
 * through which provider ({@see \DDD\Domain\AI\Services\Conversations\Trace\AgentTraceChatFactsService}).
 *
 * @phpstan-consistent-constructor
 */
class AgentTraceChatOrigin extends ValueObject
{
    /** @var int The round the request started */
    public int $turnNumber = 0;

    /** @var string|null The name of the request's author in the channel; null when the round did not start there */
    public ?string $authorName = null;

    /** @var string|null The channel's label; null for a direct conversation */
    public ?string $place = null;

    /** @var string|null The provider of the chat connection (for example `SLACK`) */
    public ?string $provider = null;

    public static function of(int $turnNumber, ?string $authorName, ?string $place, ?string $provider): static
    {
        $agentTraceChatOrigin = new static();
        $agentTraceChatOrigin->turnNumber = $turnNumber;
        $agentTraceChatOrigin->authorName = $authorName;
        $agentTraceChatOrigin->place = $place;
        $agentTraceChatOrigin->provider = $provider;
        return $agentTraceChatOrigin;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->turnNumber);
    }
}
