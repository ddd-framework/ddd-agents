<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The per-root pages of one search over several roots of a connection ({@see AgentConnectionDriveRootSearch}), in the
 * order of the roots asked
 *
 * @property AgentConnectionDriveRootSearch[] $elements
 * @method AgentConnectionDriveRootSearch[] getElements()
 */
class AgentConnectionDriveRootSearches extends ObjectSet
{
    public function findByRootItemId(string $rootItemId): ?AgentConnectionDriveRootSearch
    {
        foreach ($this->getElements() as $agentConnectionDriveRootSearch) {
            if ($agentConnectionDriveRootSearch->rootItemId === $rootItemId) {
                return $agentConnectionDriveRootSearch;
            }
        }
        return null;
    }
}
