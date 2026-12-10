<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Chat;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a chat conversation read: the rounds people started (the distinct request rows their messages became) and the
 * messages read along without an answer; read = rounds + read along, the same sum in every list.
 */
class AgentConnectionThreadReadCount extends ValueObject
{
    /** @var int The chat conversation (`AgentConnectionThread`) the counts belong to */
    public int $agentConnectionThreadId = 0;

    /** @var int The rounds people started */
    public int $roundCount = 0;

    /** @var int The messages read along without an answer */
    public int $readAlongCount = 0;

    public static function forThread(int $agentConnectionThreadId): static
    {
        $agentConnectionThreadReadCount = new static();
        $agentConnectionThreadReadCount->agentConnectionThreadId = $agentConnectionThreadId;
        return $agentConnectionThreadReadCount;
    }

    public static function uniqueKeyForThread(int $agentConnectionThreadId): string
    {
        return self::class . '_' . $agentConnectionThreadId;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyForThread($this->agentConnectionThreadId);
    }
}
