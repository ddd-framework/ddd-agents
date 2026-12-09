<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents;

use DDD\Domain\AI\Services\Connections\AgentConnectionDroppedInboundsService;
use DDD\Symfony\Commands\Agents\AgentConnectionsInboundDropsCommand;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDroppedInboundsService;

/** The drops command reading the test's in-memory list instead of the cache */
class AgentConnectionsInboundDropsProbeCommand extends AgentConnectionsInboundDropsCommand
{
    public function __construct(protected InMemoryAgentConnectionDroppedInboundsService $inMemoryAgentConnectionDroppedInboundsService)
    {
        parent::__construct();
    }

    protected function getAgentConnectionDroppedInboundsService(): AgentConnectionDroppedInboundsService
    {
        return $this->inMemoryAgentConnectionDroppedInboundsService;
    }
}
