<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissions;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionConsentRequiredException;

/**
 * The connections service of a connect with levels, without a database: rows get an id when persisted, the
 * permissions live per connection in memory, and a level is set with the service's own checks (the application's
 * ceiling, the grant's scopes); every level set is recorded
 */
class LevelsAtConnectAgentConnectionsService extends ReconnectAgentConnectionsService
{
    public int $nextConnectionId = 90;

    /** @var string[] `<connectionId> <capability> <level>` of every {@see setLevel()}, in order */
    public array $levelsSet = [];

    public function persistIgnoringRights(AgentConnection $agentConnection): void
    {
        if (!isset($agentConnection->id)) {
            $agentConnection->id = $this->nextConnectionId++;
        }
        parent::persistIgnoringRights($agentConnection);
    }

    public function ensurePermissions(AgentConnection $agentConnection, array $coveredCapabilities, ?int $grantedByAccountId, string $initialLevel = AgentConnectionPermission::LEVEL_READ): void
    {
        $this->ensuredCapabilities = $coveredCapabilities;
        $existingCapabilities = [];
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $existingCapabilities[$agentConnectionPermission->capability] = true;
            if (!in_array($agentConnectionPermission->capability, $coveredCapabilities, true)) {
                $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_OFF;
            }
        }
        foreach ($coveredCapabilities as $capability) {
            if (!isset($existingCapabilities[$capability])) {
                $this->addPermission((int)$agentConnection->id, $capability, AgentConnectionPermission::lowerLevel($initialLevel, $this->findHighestAllowedLevel($agentConnection, $capability)));
            }
        }
    }

    public function setLevel(AgentConnection $agentConnection, string $capability, string $level, int $changedByAccountId): void
    {
        $this->requireLevelAllowed($agentConnection, $capability, $level);
        $missingScopes = $this->findMissingScopes($agentConnection, $capability, $level);
        if ($missingScopes !== []) {
            throw new AgentConnectionConsentRequiredException($capability, $level, $missingScopes);
        }
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === $capability) {
                $agentConnectionPermission->level = $level;
                $this->levelsSet[] = $agentConnection->id . ' ' . $capability . ' ' . $level;
                return;
            }
        }
        throw new \LogicException("No permission row of $capability");
    }

    public function findPermissionsOfConnection(AgentConnection $agentConnection): AgentConnectionPermissions
    {
        $agentConnectionPermissions = new AgentConnectionPermissions();
        foreach ($this->permissions->getElements() as $agentConnectionPermission) {
            if ((int)$agentConnectionPermission->agentConnectionId === (int)$agentConnection->id) {
                $agentConnectionPermissions->add($agentConnectionPermission);
            }
        }
        return $agentConnectionPermissions;
    }

    public function addPermission(int $agentConnectionId, string $capability, string $level): void
    {
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = count($this->permissions->getElements()) + 1;
        $agentConnectionPermission->agentConnectionId = $agentConnectionId;
        $agentConnectionPermission->capability = $capability;
        $agentConnectionPermission->level = $level;
        $this->permissions->add($agentConnectionPermission);
    }

    /** @return array<string, string> capability => level of the connection's permissions */
    public function findLevelsByCapability(int $agentConnectionId): array
    {
        $levelsByCapability = [];
        foreach ($this->permissions->getElements() as $agentConnectionPermission) {
            if ((int)$agentConnectionPermission->agentConnectionId === $agentConnectionId) {
                $levelsByCapability[(string)$agentConnectionPermission->capability] = (string)$agentConnectionPermission->level;
            }
        }
        ksort($levelsByCapability);
        return $levelsByCapability;
    }
}
