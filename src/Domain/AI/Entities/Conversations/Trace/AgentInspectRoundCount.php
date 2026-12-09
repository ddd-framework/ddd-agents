<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * How many entries of a tab (files, runs) belong to one round: the chips of the round filter.
 *
 * @phpstan-consistent-constructor
 */
class AgentInspectRoundCount extends ValueObject
{
    public int $turnNumber = 0;

    public int $count = 0;

    public static function of(int $turnNumber, int $count): static
    {
        $agentInspectRoundCount = new static();
        $agentInspectRoundCount->turnNumber = $turnNumber;
        $agentInspectRoundCount->count = $count;
        return $agentInspectRoundCount;
    }
}
