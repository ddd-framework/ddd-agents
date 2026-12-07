<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequest;
use DDD\Domain\AI\Services\Connections\AgentConnectionApprovalRequestsService;

/**
 * The opening of approval requests without a database: the real {@see openRequest()} builds the request (stored
 * arguments, content hash); the row is kept in memory with the next id, and no approval channel is posted to.
 */
class RecordingAgentConnectionApprovalRequestsService extends AgentConnectionApprovalRequestsService
{
    /** @var AgentConnectionApprovalRequest[] every request stored, oldest first */
    public array $storedRequests = [];

    public function postToApprovalChannels(AgentConnectionApprovalRequest $agentConnectionApprovalRequest): void
    {
    }

    protected function persist(AgentConnectionApprovalRequest $agentConnectionApprovalRequest): void
    {
        $agentConnectionApprovalRequest->id ??= 500 + count($this->storedRequests);
        $this->storedRequests[] = $agentConnectionApprovalRequest;
    }
}
