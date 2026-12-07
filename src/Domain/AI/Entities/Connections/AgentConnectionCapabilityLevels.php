<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Per capability of a connection the level usable here and its cap, one entry per capability
 *
 * @property AgentConnectionCapabilityLevel[] $elements
 * @method AgentConnectionCapabilityLevel[] getElements()
 * @method AgentConnectionCapabilityLevel|null first()
 */
class AgentConnectionCapabilityLevels extends ObjectSet
{
    public function findOfCapability(string $capability): ?AgentConnectionCapabilityLevel
    {
        foreach ($this->getElements() as $agentConnectionCapabilityLevel) {
            if ($agentConnectionCapabilityLevel->capability === $capability) {
                return $agentConnectionCapabilityLevel;
            }
        }
        return null;
    }
}
