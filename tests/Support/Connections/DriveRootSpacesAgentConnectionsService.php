<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;

/** The in-memory connections service with the host's answer which spaces an account may publish a connection into */
class DriveRootSpacesAgentConnectionsService extends InMemoryAgentConnectionsService
{
    /** @var int[] */
    public array $shareableAgentSpaceIds = [];

    /** @var int[] the accounts the host lets publish into the space of a system connection */
    public array $accountIdsPublishingIntoSystemSpaces = [];

    public function findShareableAgentSpaceIdsOfAccount(AgentConnection $agentConnection, int $accountId): array
    {
        return $this->shareableAgentSpaceIds;
    }

    public function mayShareToAgentSpace(AgentConnection $agentConnection, int $accountId, int $agentSpaceId): bool
    {
        if ($agentConnection->isAgentOwned()) {
            return in_array($accountId, $this->accountIdsPublishingIntoSystemSpaces, true);
        }
        return parent::mayShareToAgentSpace($agentConnection, $accountId, $agentSpaceId);
    }
}
