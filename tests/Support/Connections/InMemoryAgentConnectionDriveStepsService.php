<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/**
 * The drive steps on the FAKE adapter, in-memory releases and a scope service of their own (no database, no walks
 * remembered from another test).
 */
class InMemoryAgentConnectionDriveStepsService extends AgentConnectionDriveStepsService
{
    public PersonStepAgentConnectionsService $inMemoryConnectionsService;

    public AgentConnectionAdapter $adapter;

    public AgentConnectionDriveScopeService $driveScopeService;

    public InMemoryStepContentSource $stepContentSource;

    public function __construct(?PersonStepAgentConnectionsService $inMemoryConnectionsService = null)
    {
        $this->inMemoryConnectionsService = $inMemoryConnectionsService ?? new PersonStepAgentConnectionsService();
        $this->adapter = new FakeAgentConnectionAdapter();
        $this->driveScopeService = new AgentConnectionDriveScopeService();
        $this->stepContentSource = new InMemoryStepContentSource();
        $this->setStepContentSources([$this->stepContentSource]);
    }

    protected function getAdapterOfConnection(AgentConnection $agentConnection): AgentConnectionAdapter
    {
        return $this->adapter;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->inMemoryConnectionsService;
    }

    protected function getDriveScopeService(): AgentConnectionDriveScopeService
    {
        return $this->driveScopeService;
    }
}
