<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDrivePlaceLevelsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/**
 * The gate on in-memory releases, a recording audit, the FAKE drive and the place levels as a fixture
 * (`$drivePlaceLevelsService`: no root carries a level unless a test adds one; no database)
 */
class PersonStepAgentConnectionOperationsService extends AgentConnectionOperationsService
{
    public PersonStepAgentConnectionsService $inMemoryConnectionsService;

    public RecordingAgentConnectionActionsService $recordingActionsService;

    public InMemoryAgentConnectionDriveStepsService $driveStepsService;

    public FixtureDrivePlaceLevelsService $drivePlaceLevelsService;

    public function __construct()
    {
        $this->inMemoryConnectionsService = new PersonStepAgentConnectionsService();
        $this->recordingActionsService = new RecordingAgentConnectionActionsService();
        $this->driveStepsService = new InMemoryAgentConnectionDriveStepsService($this->inMemoryConnectionsService);
        $this->drivePlaceLevelsService = new FixtureDrivePlaceLevelsService();
    }

    protected function findDriveAdapterOfConnection(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
    {
        return new FakeAgentConnectionAdapter();
    }

    protected function getDrivePlaceLevelsService(): AgentConnectionDrivePlaceLevelsService
    {
        return $this->drivePlaceLevelsService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->inMemoryConnectionsService;
    }

    protected function getActionsService(): AgentConnectionActionsService
    {
        return $this->recordingActionsService;
    }

    protected function getDriveStepsService(): AgentConnectionDriveStepsService
    {
        return $this->driveStepsService;
    }
}
