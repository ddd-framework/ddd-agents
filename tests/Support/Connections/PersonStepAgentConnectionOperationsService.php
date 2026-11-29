<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/** The gate on in-memory releases, a recording audit and the FAKE drive (no database) */
class PersonStepAgentConnectionOperationsService extends AgentConnectionOperationsService
{
    public PersonStepAgentConnectionsService $inMemoryConnectionsService;

    public RecordingAgentConnectionActionsService $recordingActionsService;

    public InMemoryAgentConnectionDriveStepsService $driveStepsService;

    public function __construct()
    {
        $this->inMemoryConnectionsService = new PersonStepAgentConnectionsService();
        $this->recordingActionsService = new RecordingAgentConnectionActionsService();
        $this->driveStepsService = new InMemoryAgentConnectionDriveStepsService($this->inMemoryConnectionsService);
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
