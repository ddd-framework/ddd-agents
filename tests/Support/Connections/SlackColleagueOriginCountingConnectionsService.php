<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;

/** Every reach of a chat turn runs on its own chat connection; the lookups are counted */
class SlackColleagueOriginCountingConnectionsService extends InMemoryAgentConnectionsService
{
    public int $originLookups = 0;

    public function isOriginChatConnectionOfConversation(AgentConnection $agentConnection, int $accountId, int $aIConversationId): bool
    {
        $this->originLookups++;
        return true;
    }
}
