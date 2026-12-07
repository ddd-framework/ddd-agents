<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsOverviewMCPPackage;

/** `listConnections` over one fixture connection and the in-memory connections service (no database) */
class ChannelNamesOverviewTestMCPPackage extends AgentConnectionsOverviewMCPPackage
{
    public function __construct(
        public AgentConnection $fixtureConnection,
        public SkippedDrivesAgentConnectionOperationsService $fixtureOperationsService
    ) {
    }

    protected function findUsableConnections(AgentToolCallProvenance $callProvenance): AgentConnections
    {
        $agentConnections = AgentConnections::newInstance();
        $agentConnections->add($this->fixtureConnection);
        return $agentConnections;
    }

    protected function getOperationsService(): AgentConnectionOperationsService
    {
        return $this->fixtureOperationsService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->fixtureOperationsService->inMemoryAgentConnectionsService;
    }
}
