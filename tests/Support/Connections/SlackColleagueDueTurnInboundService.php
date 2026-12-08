<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessagesService;

/** A debounced turn of a conversation row the test gives, with the waiting messages of the given service */
class SlackColleagueDueTurnInboundService extends AgentConnectionInboundService
{
    public ?AgentConnectionThread $agentConnectionThread = null;

    public function __construct(public SlackColleagueWaitingMessagesService $waitingMessagesService)
    {
    }

    protected function findThreadByIdIgnoringRights(int $agentConnectionThreadId): ?AgentConnectionThread
    {
        return $this->agentConnectionThread;
    }

    protected function getThreadMessagesService(): AgentConnectionThreadMessagesService
    {
        return $this->waitingMessagesService;
    }
}
