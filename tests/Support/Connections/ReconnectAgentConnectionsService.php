<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;

/**
 * The connections service of a completed consent without a database: the rows live in `connectionsById`, a write is
 * counted, the permissions a grant covers are recorded, the connections of the stage are the rows that are not REVOKED
 */
class ReconnectAgentConnectionsService extends InMemoryAgentConnectionsService
{
    /** @var int[] the ids of the persisted rows, in order */
    public array $persistedConnectionIds = [];

    /** @var string[] the capabilities of the last {@see ensurePermissions()} */
    public array $ensuredCapabilities = [];

    public function persistIgnoringRights(AgentConnection $agentConnection): void
    {
        $this->connectionsById[(int)$agentConnection->id] = $agentConnection;
        $this->persistedConnectionIds[] = (int)$agentConnection->id;
    }

    public function ensurePermissions(AgentConnection $agentConnection, array $coveredCapabilities, ?int $grantedByAccountId, string $initialLevel = AgentConnectionPermission::LEVEL_READ): void
    {
        $this->ensuredCapabilities = $coveredCapabilities;
    }

    public function findOfStage(?int $ownerAccountId = null, bool $onlySystem = false, ?string $provider = null): AgentConnections
    {
        $agentConnections = new AgentConnections();
        foreach (array_reverse($this->connectionsById, true) as $agentConnection) {
            if ($agentConnection->status === AgentConnection::STATUS_REVOKED
                || ($ownerAccountId !== null && (int)$agentConnection->accountId !== $ownerAccountId)
                || ($provider !== null && $agentConnection->provider !== $provider)
                || ($onlySystem && !$agentConnection->isAgentOwned())) {
                continue;
            }
            $agentConnections->add($agentConnection);
        }
        return $agentConnections;
    }
}
