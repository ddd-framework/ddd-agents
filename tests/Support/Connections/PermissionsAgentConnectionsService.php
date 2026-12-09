<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnections;

/**
 * The connections without a database for the permissions management: spaces the owner may share with, settings
 * written in memory (`$persistedProperties`), levels set in memory, names of spaces and accounts
 */
class PermissionsAgentConnectionsService extends InMemoryAgentConnectionsService
{
    /** @var int[] */
    public array $shareableAgentSpaceIds = [];

    /** @var string[] the properties written, as "<connection id>:<property>" */
    public array $persistedProperties = [];

    public function findShareableAgentSpaceIdsOfAccount(AgentConnection $agentConnection, int $accountId): array
    {
        if ($agentConnection->isAgentOwned()) {
            return $this->shareableAgentSpaceIds;
        }
        return (int)$agentConnection->accountId === $accountId ? $this->shareableAgentSpaceIds : [];
    }

    public function mayShareToAgentSpace(AgentConnection $agentConnection, int $accountId, int $agentSpaceId): bool
    {
        return in_array($agentSpaceId, $this->findShareableAgentSpaceIdsOfAccount($agentConnection, $accountId), true);
    }

    public function persistPropertiesIgnoringRights(AgentConnection $agentConnection, string ...$propertyNames): void
    {
        foreach ($propertyNames as $propertyName) {
            $this->persistedProperties[] = $agentConnection->id . ':' . $propertyName;
        }
    }

    /** @var string[] the provider failures recorded on a connection, as "<connection id>:<context>" */
    public array $recordedProviderFailures = [];

    public function recordProviderCallFailure(AgentConnection $agentConnection, \Throwable $callFailure, string $context = ''): string
    {
        $this->recordedProviderFailures[] = $agentConnection->id . ':' . $context;
        return $callFailure->getMessage();
    }

    /** A new row takes the next free id and is kept in memory */
    public function persistIgnoringRights(AgentConnection $agentConnection): void
    {
        if (!isset($agentConnection->id)) {
            $agentConnection->id = 900 + count($this->connectionsById);
        }
        $this->connectionsById[(int)$agentConnection->id] = $agentConnection;
    }

    public function setLevel(AgentConnection $agentConnection, string $capability, string $level, int $changedByAccountId): void
    {
        foreach ($this->permissions->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === $capability && (int)$agentConnectionPermission->agentConnectionId === (int)$agentConnection->id) {
                $previousLevel = $agentConnectionPermission->level;
                $agentConnectionPermission->level = $level;
                $this->getPermissionChangesServiceForTest()->recordChange($agentConnection, \DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange::KIND_LEVEL, $capability, null, $previousLevel, $level, $this->getPermissionChangeTrigger(), $changedByAccountId);
                return;
            }
        }
    }

    public function findPermissionsOfConnection(AgentConnection $agentConnection): \DDD\Domain\AI\Entities\Connections\AgentConnectionPermissions
    {
        $permissionsOfConnection = new \DDD\Domain\AI\Entities\Connections\AgentConnectionPermissions();
        foreach ($this->permissions->getElements() as $agentConnectionPermission) {
            if ((int)$agentConnectionPermission->agentConnectionId === (int)$agentConnection->id) {
                $permissionsOfConnection->add($agentConnectionPermission);
            }
        }
        return $permissionsOfConnection;
    }

    public function findActiveReleasesOfConnection(AgentConnection $agentConnection): \DDD\Domain\AI\Entities\Connections\AgentConnectionReleases
    {
        $releasesOfConnection = new \DDD\Domain\AI\Entities\Connections\AgentConnectionReleases();
        foreach (parent::findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ((int)$agentConnectionRelease->agentConnectionId === (int)$agentConnection->id) {
                $releasesOfConnection->add($agentConnectionRelease);
            }
        }
        return $releasesOfConnection;
    }

    public function findMissingScopes(AgentConnection $agentConnection, string $capability, string $level): array
    {
        return [];
    }

    public function findOfStage(?int $ownerAccountId = null, bool $onlySystem = false, ?string $provider = null): AgentConnections
    {
        $connectionsOfStage = AgentConnections::newInstance();
        foreach ($this->connectionsById as $agentConnection) {
            if (($ownerAccountId === null || (int)$agentConnection->accountId === $ownerAccountId) && (!$onlySystem || $agentConnection->isAgentOwned())) {
                $connectionsOfStage->add($agentConnection);
            }
        }
        return $connectionsOfStage;
    }

    public function findUsableConnectionsOfAccount(int $accountId, \DDD\Domain\AI\Services\Connections\AgentConnectionReach $agentConnectionReach): AgentConnections
    {
        $usableConnections = AgentConnections::newInstance();
        foreach ($this->connectionsById as $agentConnection) {
            if ($this->getAccessOfAccount($agentConnection, $accountId, $agentConnectionReach) !== null) {
                $usableConnections->add($agentConnection);
            }
        }
        return $usableConnections;
    }

    public function describeAgentSpace(int $agentSpaceId): string
    {
        return 'Space ' . $agentSpaceId;
    }

    public function describeAccount(int $accountId): string
    {
        return 'Person ' . $accountId;
    }

    /** A permission row of the test */
    public function addPermission(int $agentConnectionId, string $capability, string $level): void
    {
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 100 + $this->permissions->count();
        $agentConnectionPermission->agentConnectionId = $agentConnectionId;
        $agentConnectionPermission->capability = $capability;
        $agentConnectionPermission->level = $level;
        $this->permissions->add($agentConnectionPermission);
    }

    protected function getPermissionChangesServiceForTest(): \DDD\Domain\AI\Services\Connections\AgentConnectionPermissionChangesService
    {
        return $this->getPermissionChangesService();
    }
}
