<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The counts per round of a tab, oldest round first.
 *
 * @property AgentInspectRoundCount[] $elements
 * @method AgentInspectRoundCount[] getElements()
 * @method AgentInspectRoundCount|null first()
 * @method AgentInspectRoundCount|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectRoundCounts extends ObjectSet
{
    /** @param array<int, int> $countsByTurnNumber */
    public static function ofCounts(array $countsByTurnNumber): static
    {
        ksort($countsByTurnNumber);
        $agentInspectRoundCounts = new static();
        foreach ($countsByTurnNumber as $turnNumber => $count) {
            $agentInspectRoundCount = AgentInspectRoundCount::of((int)$turnNumber, (int)$count);
            $agentInspectRoundCounts->add($agentInspectRoundCount);
        }
        return $agentInspectRoundCounts;
    }
}
