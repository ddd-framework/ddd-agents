<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * How many conversations of the caller's history work in one space (the conversations list with
 * `includeCountsByAgentSpace`): the space, its key and kind when it is anchored, and the count. A row without a space
 * counts the conversations at account level.
 */
class AgentSpaceConversationCount extends ValueObject
{
    /** @var int|null The space; null = account level */
    public ?int $agentSpaceId = null;

    /** @var string|null The key of an anchored space; null for a space without an anchor and for account level */
    public ?string $agentSpaceKey = null;

    /** @var string|null The kind of an anchored space (SHARED, PERSONAL; RECORD reserved) */
    public ?string $kind = null;

    /** @var int The number of conversations */
    public int $count = 0;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)($this->agentSpaceId ?? 'account'));
    }
}
