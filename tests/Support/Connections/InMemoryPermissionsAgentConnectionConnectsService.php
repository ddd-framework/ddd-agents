<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelRequests;
use DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/** The connects service on an in-memory connections service: the reconsent's own rules without a provider */
class InMemoryPermissionsAgentConnectionConnectsService extends AgentConnectionConnectsService
{
    public function __construct(protected InMemoryAgentConnectionsService $inMemoryAgentConnectionsService)
    {
    }

    public function buildCurrentLevelRequestsForTest(AgentConnection $agentConnection): AgentConnectionLevelRequests
    {
        return $this->buildCurrentLevelRequests($agentConnection);
    }

    /**
     * @param array<string, mixed> $stateParameters
     * @param string[] $coveredCapabilities
     */
    public function shareConnectionChosenAtConnectForTest(AgentConnection $agentConnection, array $stateParameters, array $coveredCapabilities, int $accountId): void
    {
        $this->shareConnectionChosenAtConnect($agentConnection, $stateParameters, $coveredCapabilities, $accountId);
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->inMemoryAgentConnectionsService;
    }
}
