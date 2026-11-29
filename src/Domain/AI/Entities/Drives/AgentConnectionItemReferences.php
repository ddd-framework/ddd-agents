<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The items of the call's connected drives that one provider item id names: one per mounted space that knows it. One
 * element = the bare id is unambiguous; several = the tool names their references instead of guessing.
 *
 * @property AgentConnectionItemReference[] $elements
 * @method AgentConnectionItemReference[] getElements()
 * @method AgentConnectionItemReference|null first()
 */
class AgentConnectionItemReferences extends ObjectSet
{
    /** How many different connections hold these items (two spaces of one connection are one) */
    public function countConnections(): int
    {
        $connectionIds = [];
        foreach ($this->getElements() as $agentConnectionItemReference) {
            $connectionIds[$agentConnectionItemReference->agentConnectionId] = true;
        }
        return count($connectionIds);
    }

    /** The references as a tool's answer names them: `external/18` (connection 6), `external/41` (connection 7) */
    public function describeReferences(): string
    {
        $descriptions = [];
        foreach ($this->getElements() as $agentConnectionItemReference) {
            $descriptions[] = sprintf('%s (connection %d)', $agentConnectionItemReference->reference, $agentConnectionItemReference->agentConnectionId);
        }
        return implode(', ', $descriptions);
    }
}
