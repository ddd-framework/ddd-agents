<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;

/**
 * The outward gate of {@see DrivePlaceLevelGateAgentConnectionOperationsService} with the level check of the real gate:
 * a step whose needed level is above `$fixtureLevel` is refused ({@see AgentConnectionRefusedException}) before the
 * place and the consent decision, as `AgentConnectionOperationsService::requireLevel()` refuses it.
 */
class LevelRefusingDrivePlaceLevelGateAgentConnectionOperationsService extends DrivePlaceLevelGateAgentConnectionOperationsService
{
    protected function requireLevel(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): string
    {
        if (AgentConnectionPermission::rankOfLevel($this->fixtureLevel) < AgentConnectionPermission::rankOfLevel($neededLevel)) {
            throw new AgentConnectionRefusedException("The connection allows FILES only at level {$this->fixtureLevel}; this step needs $neededLevel.");
        }
        return $this->fixtureLevel;
    }
}
