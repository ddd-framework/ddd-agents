<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Spaces an account may choose ({@see AgentSpaceChoice}), in the order of the list: Shared, Personal, then (later)
 * the record kinds.
 *
 * @property AgentSpaceChoice[] $elements
 * @method AgentSpaceChoice getByUniqueKey(string $uniqueKey)
 * @method AgentSpaceChoice[] getElements()
 * @method AgentSpaceChoice|null first()
 */
class AgentSpaceChoices extends ObjectSet
{
    /** The choice of `$agentSpaceKey`, or null */
    public function findByAgentSpaceKey(string $agentSpaceKey): ?AgentSpaceChoice
    {
        foreach ($this->getElements() as $agentSpaceChoice) {
            if ($agentSpaceChoice->agentSpaceKey === $agentSpaceKey) {
                return $agentSpaceChoice;
            }
        }
        return null;
    }
}
