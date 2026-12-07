<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsBaseMCPPackage;

/**
 * The connection resolution of a connection tool package on a given connection set and an in-memory connection
 * service: the path a tool takes before the picker ({@see AgentConnectionsBaseMCPPackage::resolveConnection()}).
 */
class ConnectionResolvingTestMCPPackage extends AgentConnectionsBaseMCPPackage
{
    public function __construct(
        public AgentConnectionsService $testAgentConnectionsService,
        public AgentConnections $testUsableConnections
    ) {
    }

    public function resolveConnectionOfCall(AgentToolCallProvenance $callProvenance, string $capability): AgentConnection
    {
        return $this->resolveConnection($callProvenance, null, $capability);
    }

    protected function findUsableConnections(AgentToolCallProvenance $callProvenance): AgentConnections
    {
        return $this->testUsableConnections;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->testAgentConnectionsService;
    }
}
