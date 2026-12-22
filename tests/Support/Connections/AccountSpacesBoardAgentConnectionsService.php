<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionReleases;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use LogicException;
use RuntimeException;

/**
 * The board service with the host hook of a release to every space of an account under the test's control: spaces the
 * hook leaves out, or a hook that throws
 */
class AccountSpacesBoardAgentConnectionsService extends BoardAgentConnectionsService
{
    /** @var int[] spaces the hook leaves out although the account may share with them */
    public array $coverageRefusedAgentSpaceIds = [];

    /** Whether the hook throws (the host cannot answer) */
    public bool $coverageThrows = false;

    /** How often the hook was asked to name every covered space */
    public int $coverageListCount = 0;

    /**
     * A host with hundreds of spaces per account: it answers one space ({@see isAgentSpaceCoveredByAccountSpacesRelease()})
     * from `$hostCoveredAgentSpaceIds` and never lists them; the list hook then fails the test when asked
     */
    public bool $hostAnswersOneSpaceOnly = false;

    /** @var int[] the spaces the one-space answer covers */
    public array $hostCoveredAgentSpaceIds = [];

    /** How often the one-space hook was asked */
    public int $coverageSingleCount = 0;

    /** @var int[]|null what {@see findAccountIdsWhoseSpacesMayIncludeAgentSpace()} answers */
    public ?array $accountIdsWhoseSpacesMayIncludeAgentSpace = null;

    /** @var int[]|null what {@see findAllMemberAgentSpaceIdsOfAccount()} answers */
    public ?array $allMemberAgentSpaceIdsOfAccount = null;

    /** Whether {@see findAllMemberAgentSpaceIdsOfAccount()} throws */
    public bool $allMemberAgentSpaceIdsThrow = false;

    /** @var array<int, int[]|null> the account filter of every load of the releases to every space of an account, in order */
    public array $accountSpacesReleaseLoads = [];

    /** @var int[] the ids every single release to every space of an account was loaded by, in order */
    public array $accountSpacesReleaseIdLoads = [];

    public function findAllMemberAgentSpaceIdsOfAccount(int $accountId): ?array
    {
        if ($this->allMemberAgentSpaceIdsThrow) {
            throw new RuntimeException('the host cannot name the spaces of the account now');
        }
        return $this->allMemberAgentSpaceIdsOfAccount;
    }

    public function findActiveAccountSpacesReleases(?array $grantedByAccountIds = null): AgentConnectionReleases
    {
        $this->accountSpacesReleaseLoads[] = $grantedByAccountIds;
        return parent::findActiveAccountSpacesReleases($grantedByAccountIds);
    }

    protected function findActiveAccountSpacesReleaseById(int $agentConnectionReleaseId): ?AgentConnectionRelease
    {
        $this->accountSpacesReleaseIdLoads[] = $agentConnectionReleaseId;
        return parent::findActiveAccountSpacesReleaseById($agentConnectionReleaseId);
    }

    /**
     * The connections the account reaches through a release to every space of an account
     *
     * @return int[]
     */
    public function findConnectionIdsReachedThroughAccountSpacesReleasesForTest(int $accountId, AgentConnectionReach $agentConnectionReach): array
    {
        return $this->findConnectionIdsReachedThroughAccountSpacesReleases($accountId, $agentConnectionReach);
    }

    public function isAgentSpaceCoveredByAccountSpacesRelease(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease, int $agentSpaceId): bool
    {
        $this->coverageSingleCount++;
        if ($this->hostAnswersOneSpaceOnly) {
            return in_array($agentSpaceId, $this->hostCoveredAgentSpaceIds, true);
        }
        return parent::isAgentSpaceCoveredByAccountSpacesRelease($agentConnection, $agentConnectionRelease, $agentSpaceId);
    }

    public function findAccountIdsWhoseSpacesMayIncludeAgentSpace(int $agentSpaceId): ?array
    {
        return $this->accountIdsWhoseSpacesMayIncludeAgentSpace;
    }

    public function findAgentSpaceIdsCoveredByAccountSpacesRelease(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease): array
    {
        $this->coverageListCount++;
        if ($this->hostAnswersOneSpaceOnly) {
            throw new LogicException('a read of one space listed every covered space');
        }
        if ($this->coverageThrows) {
            throw new RuntimeException('the host cannot tell the spaces now');
        }
        return array_values(array_diff(parent::findAgentSpaceIdsCoveredByAccountSpacesRelease($agentConnection, $agentConnectionRelease), $this->coverageRefusedAgentSpaceIds));
    }

    public function writeMainMarkOfReleaseForTest(AgentConnectionRelease $agentConnectionRelease, string $capability, bool $isMain, int $agentSpaceId): void
    {
        $this->writeMainMarkOfRelease($agentConnectionRelease, $capability, $isMain, $agentSpaceId);
    }

    /** The package's own write of a release (the in-memory parent keeps releases without it) */
    public function persistReleaseAsThePackageDoes(AgentConnectionRelease $agentConnectionRelease): void
    {
        AgentConnectionsService::persistRelease($agentConnectionRelease);
    }
}
