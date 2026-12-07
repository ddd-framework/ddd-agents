<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionReleases;

/** The in-memory connections whose releases hold only for the connections named in {@see $releasedConnectionIds} */
class PerConnectionReleasesAgentConnectionsService extends InMemoryAgentConnectionsService
{
    /** @var int[] The connections the releases of {@see $releases} belong to; every other connection has none */
    public array $releasedConnectionIds = [];

    public function findActiveReleasesOfConnection(AgentConnection $agentConnection): AgentConnectionReleases
    {
        if (!in_array((int)$agentConnection->id, $this->releasedConnectionIds, true)) {
            return new AgentConnectionReleases();
        }
        return parent::findActiveReleasesOfConnection($agentConnection);
    }
}
