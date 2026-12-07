<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/** Opens the gate's provider call and its usability check to a test, on the board's connections and a recording audit */
class ProviderCallAgentConnectionOperationsService extends AgentConnectionOperationsService
{
    public BoardAgentConnectionsService $boardConnectionsService;

    public RecordingAgentConnectionActionsService $recordingActionsService;

    public function __construct()
    {
        $this->boardConnectionsService = new BoardAgentConnectionsService();
        $this->recordingActionsService = new RecordingAgentConnectionActionsService();
    }

    public function callProviderForTest(AgentConnectionOperation $agentConnectionOperation, callable $providerCall): mixed
    {
        return $this->callProvider($agentConnectionOperation, $providerCall(...), 'target');
    }

    public function requireUsableConnectionForTest(AgentConnectionOperation $agentConnectionOperation): void
    {
        $this->requireUsableConnection($agentConnectionOperation);
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->boardConnectionsService;
    }

    protected function getActionsService(): AgentConnectionActionsService
    {
        return $this->recordingActionsService;
    }
}
