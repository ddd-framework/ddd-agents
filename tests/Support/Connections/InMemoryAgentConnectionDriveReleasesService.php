<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootReleases;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoots;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveReleasesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/**
 * The drive releases service on in-memory roots and releases (no database): the rows a write stores are kept in order,
 * the boundary lines stay on the connection object, the adapter is the fake, the audit a recording double.
 */
class InMemoryAgentConnectionDriveReleasesService extends AgentConnectionDriveReleasesService
{
    /** @var AgentConnectionDriveRoot[] every stored root, oldest first */
    public array $storedRoots = [];

    /** @var AgentConnectionDriveRootRelease[] every stored release of a root, oldest first */
    public array $storedRootReleases = [];

    /** How often single columns of a stored root were written */
    public int $rootColumnWrites = 0;

    /** How often the boundary lines of a connection were written */
    public int $scopeBoundaryWrites = 0;

    public DriveRootSpacesAgentConnectionsService $inMemoryConnectionsService;

    public RecordingAgentConnectionActionsService $recordingActionsService;

    public function __construct()
    {
        $this->inMemoryConnectionsService = new DriveRootSpacesAgentConnectionsService();
        $this->inMemoryConnectionsService->driveReleasesService = $this;
        $this->recordingActionsService = new RecordingAgentConnectionActionsService();
    }

    public function findRootsOfConnection(AgentConnection $agentConnection, bool $withRevoked = false): AgentConnectionDriveRoots
    {
        $agentConnectionDriveRoots = AgentConnectionDriveRoots::newInstance();
        foreach ($this->storedRoots as $agentConnectionDriveRoot) {
            if ($agentConnectionDriveRoot->agentConnectionId === $agentConnection->id && ($withRevoked || !$agentConnectionDriveRoot->hasEnded())) {
                $agentConnectionDriveRoots->add($agentConnectionDriveRoot);
            }
        }
        return $agentConnectionDriveRoots;
    }

    public function findRootReleasesOfConnection(AgentConnection $agentConnection, bool $withRevoked = false): AgentConnectionDriveRootReleases
    {
        $agentConnectionDriveRootReleases = AgentConnectionDriveRootReleases::newInstance();
        foreach ($this->storedRootReleases as $agentConnectionDriveRootRelease) {
            if ($agentConnectionDriveRootRelease->agentConnectionId === $agentConnection->id && ($withRevoked || $agentConnectionDriveRootRelease->isActive())) {
                $agentConnectionDriveRootReleases->add($agentConnectionDriveRootRelease);
            }
        }
        return $agentConnectionDriveRootReleases;
    }

    protected function persistRoot(AgentConnectionDriveRoot $agentConnectionDriveRoot, string ...$propertyNames): AgentConnectionDriveRoot
    {
        if (!isset($agentConnectionDriveRoot->id)) {
            $agentConnectionDriveRoot->id = count($this->storedRoots) + 1;
            $this->storedRoots[] = $agentConnectionDriveRoot;
        }
        $this->rootColumnWrites += $propertyNames !== [] ? 1 : 0;
        return $agentConnectionDriveRoot;
    }

    protected function persistRootRelease(AgentConnectionDriveRootRelease $agentConnectionDriveRootRelease, string ...$propertyNames): AgentConnectionDriveRootRelease
    {
        if (!isset($agentConnectionDriveRootRelease->id)) {
            $agentConnectionDriveRootRelease->id = count($this->storedRootReleases) + 1;
            $this->storedRootReleases[] = $agentConnectionDriveRootRelease;
        }
        return $agentConnectionDriveRootRelease;
    }

    protected function persistScopeBoundaries(AgentConnection $agentConnection): void
    {
        $this->scopeBoundaryWrites++;
    }

    protected function requireDriveAdapter(AgentConnection $agentConnection): DriveAgentConnectionAdapter
    {
        return new FakeAgentConnectionAdapter();
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->inMemoryConnectionsService;
    }

    protected function getActionsService(): AgentConnectionActionsService
    {
        return $this->recordingActionsService;
    }
}
