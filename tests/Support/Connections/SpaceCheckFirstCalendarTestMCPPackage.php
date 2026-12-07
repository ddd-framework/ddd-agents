<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsCalendarMCPPackage;

/**
 * The calendar tools on one fixture connection, the in-memory connections service and the gate of
 * {@see SkippedDrivesAgentConnectionOperationsService} (widgets recorded, refusals counted): which gate refuses first.
 */
class SpaceCheckFirstCalendarTestMCPPackage extends AgentConnectionsCalendarMCPPackage
{
    public function __construct(
        public AgentConnection $fixtureConnection,
        public SkippedDrivesAgentConnectionOperationsService $fixtureOperationsService
    ) {
    }

    protected function resolveConnection(AgentToolCallProvenance $callProvenance, ?string $connectionReference, string $capability = ''): AgentConnection
    {
        return $this->fixtureConnection;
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
