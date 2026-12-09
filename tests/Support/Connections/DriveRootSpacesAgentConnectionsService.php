<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveReleasesService;

/**
 * The in-memory connections service with the host's answer which spaces an account may publish a connection into, and
 * in which spaces a share may keep the whole My Drive as a root
 */
class DriveRootSpacesAgentConnectionsService extends InMemoryAgentConnectionsService
{
    /** @var int[] */
    public array $shareableAgentSpaceIds = [];

    /** The drive releases service the test runs (set by it), for the roots-only releases written again after a whole share ends */
    public ?AgentConnectionDriveReleasesService $driveReleasesService = null;

    /** @var int[] the accounts the host lets publish into the space of a system connection */
    public array $accountIdsPublishingIntoSystemSpaces = [];

    /** @var int[] the spaces the host lets a share keep the whole My Drive as a root in (none: the package's default) */
    public array $myDriveRootShareableAgentSpaceIds = [];

    /** The purpose a test gives a connection (a team drive: TEAM); unset ones read the purpose of their ownership */
    /** @var array<int, string> */
    public array $purposesByConnectionId = [];

    public function findPurposeOfConnection(AgentConnection $agentConnection): ?string
    {
        return $this->purposesByConnectionId[(int)$agentConnection->id] ?? parent::findPurposeOfConnection($agentConnection);
    }

    protected function mayShareWholeMyDriveRoot(AgentConnection $agentConnection, int $agentSpaceId, int $accountId): bool
    {
        return in_array($agentSpaceId, $this->myDriveRootShareableAgentSpaceIds, true);
    }

    public function findShareableAgentSpaceIdsOfAccount(AgentConnection $agentConnection, int $accountId): array
    {
        return $this->shareableAgentSpaceIds;
    }

    protected function restoreDriveRootsOnlyReleases(AgentConnection $agentConnection, array $agentSpaceIds, int $changedByAccountId): void
    {
        foreach ($agentSpaceIds as $agentSpaceId) {
            $this->driveReleasesService?->syncDriveRootsOnlyRelease($agentConnection, $agentSpaceId, $changedByAccountId, AgentConnectionPermission::LEVEL_READ, true);
        }
    }

    public function mayShareToAgentSpace(AgentConnection $agentConnection, int $accountId, int $agentSpaceId): bool
    {
        if ($agentConnection->isAgentOwned()) {
            return in_array($accountId, $this->accountIdsPublishingIntoSystemSpaces, true);
        }
        return parent::mayShareToAgentSpace($agentConnection, $accountId, $agentSpaceId);
    }
}
