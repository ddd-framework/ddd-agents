<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionReleases;

/**
 * The connections service of the connection board tests: releases of several connections kept apart, the spaces an
 * account may share with fixed by the test, and the atomic status writes applied to the in-memory rows (the
 * conditional WHERE of the real DQL: the row changes only from one of the named statuses).
 */
class BoardAgentConnectionsService extends InMemoryAgentConnectionsService
{
    /** @var int[] what {@see findShareableAgentSpaceIdsOfAccount()} answers */
    public array $shareableAgentSpaceIds = [];

    /** @var string[] the SET clauses written, in order */
    public array $executedUpdates = [];

    public function findShareableAgentSpaceIdsOfAccount(AgentConnection $agentConnection, int $accountId): array
    {
        return $this->shareableAgentSpaceIds;
    }

    public function findActiveReleasesOfConnection(AgentConnection $agentConnection): AgentConnectionReleases
    {
        $activeReleases = new AgentConnectionReleases();
        foreach ($this->releases->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->isActive() && (int)$agentConnectionRelease->agentConnectionId === (int)$agentConnection->id) {
                $activeReleases->add($agentConnectionRelease);
            }
        }
        return $activeReleases;
    }

    protected function executeConnectionUpdate(string $setAndWhereClause, array $parameters): int
    {
        $this->executedUpdates[] = $setAndWhereClause;
        $agentConnection = $this->connectionsById[(int)($parameters['agentConnectionId'] ?? 0)] ?? null;
        $newStatus = $parameters['grantRevokedStatus'] ?? $parameters['expiredStatus'] ?? $parameters['pausedStatus'] ?? null;
        if ($agentConnection === null || $newStatus === null) {
            return 1;
        }
        $fromStatuses = $parameters['liveStatuses'] ?? [$parameters['connectedStatus'] ?? null];
        if (!in_array($agentConnection->status, $fromStatuses, true)) {
            return 0;
        }
        if (isset($parameters['pauseLimit']) && $agentConnection->consecutiveErrorCount + 1 < (int)$parameters['pauseLimit']) {
            return 0;
        }
        return 1;
    }
}
