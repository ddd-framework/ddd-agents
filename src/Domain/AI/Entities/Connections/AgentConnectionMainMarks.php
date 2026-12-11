<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The agent spaces and capabilities in which one connection is the main connection, each once
 *
 * @property AgentConnectionMainMark[] $elements
 * @method AgentConnectionMainMark[] getElements()
 * @method AgentConnectionMainMark|null first()
 */
class AgentConnectionMainMarks extends ObjectSet
{
    /** @return int[] the spaces in which the connection is the main one of `$capability` (the owner's place left out) */
    public function getAgentSpaceIdsOfCapability(string $capability): array
    {
        $agentSpaceIds = [];
        foreach ($this->getElements() as $agentConnectionMainMark) {
            if ($agentConnectionMainMark->capability === $capability && $agentConnectionMainMark->agentSpaceId !== null) {
                $agentSpaceIds[] = $agentConnectionMainMark->agentSpaceId;
            }
        }
        return $agentSpaceIds;
    }
}
