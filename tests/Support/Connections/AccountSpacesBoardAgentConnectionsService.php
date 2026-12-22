<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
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

    /** The package's own write of a release (the in-memory parent keeps releases without it) */
    public function persistReleaseAsThePackageDoes(AgentConnectionRelease $agentConnectionRelease): void
    {
        AgentConnectionsService::persistRelease($agentConnectionRelease);
    }
}
