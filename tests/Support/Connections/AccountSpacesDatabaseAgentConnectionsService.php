<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/**
 * The connections service on the database with the host's sharing and membership answers fixed by the test (the
 * package's defaults share a personal connection with no space)
 */
class AccountSpacesDatabaseAgentConnectionsService extends AgentConnectionsService
{
    /** @var int[] what {@see findShareableAgentSpaceIdsOfAccount()} answers */
    public array $shareableAgentSpaceIds = [];

    /** @var array<int, int[]> account id => the spaces it is a member of */
    public array $memberAgentSpaceIdsByAccountId = [];

    public function findShareableAgentSpaceIdsOfAccount(AgentConnection $agentConnection, int $accountId): array
    {
        return $this->shareableAgentSpaceIds;
    }

    /**
     * The connections the account reaches through a release to every space of an account (the part of the connection
     * lists that does not depend on the connections configuration of the test process)
     *
     * @return int[]
     */
    public function findConnectionIdsReachedThroughAccountSpacesReleasesForTest(int $accountId, AgentConnectionReach $agentConnectionReach): array
    {
        return $this->findConnectionIdsReachedThroughAccountSpacesReleases($accountId, $agentConnectionReach);
    }

    /** @var int[]|null what {@see findAccountIdsWhoseSpacesMayIncludeAgentSpace()} answers */
    public ?array $accountIdsWhoseSpacesMayIncludeAgentSpace = null;

    public function findAccountIdsWhoseSpacesMayIncludeAgentSpace(int $agentSpaceId): ?array
    {
        return $this->accountIdsWhoseSpacesMayIncludeAgentSpace;
    }

    /** @var int[]|null what {@see findAllMemberAgentSpaceIdsOfAccount()} answers */
    public ?array $allMemberAgentSpaceIdsOfAccount = null;

    public function findAllMemberAgentSpaceIdsOfAccount(int $accountId): ?array
    {
        return $this->allMemberAgentSpaceIdsOfAccount;
    }

    public function findActiveAccountSpacesReleaseByIdForTest(int $agentConnectionReleaseId): ?AgentConnectionRelease
    {
        return $this->findActiveAccountSpacesReleaseById($agentConnectionReleaseId);
    }

    public function isAccountMemberOfAgentSpace(int $accountId, int $agentSpaceId): bool
    {
        return in_array($agentSpaceId, $this->memberAgentSpaceIdsByAccountId[$accountId] ?? [], true);
    }
}
