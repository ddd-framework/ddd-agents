<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatConversationsService;

/** The service with the chat conversation of a connection scripted; counts how often a route asked for it */
class ThreadOfConnectionChatConversationsServiceDouble extends AgentConnectionChatConversationsService
{
    public ?AgentConnectionThread $agentConnectionThread = null;

    public int $threadReads = 0;

    public function __construct()
    {
    }

    public function findThreadOfConnection(AgentConnection $agentConnection, int $agentConnectionThreadId): ?AgentConnectionThread
    {
        $this->threadReads++;
        return $this->agentConnectionThread;
    }
}
