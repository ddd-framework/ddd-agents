<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;

/**
 * The recording inbound dispatch whose drops reach a real list of recent drops and warning throttle, kept in memory
 * ({@see InMemoryAgentConnectionDroppedInboundsService}): what the list and the issues log get end to end
 */
class InMemoryListDroppedInboundDispatchService extends RecordingDroppedInboundDispatchService
{
    public InMemoryAgentConnectionDroppedInboundsService $inMemoryAgentConnectionDroppedInboundsService;

    public function __construct()
    {
        $this->inMemoryAgentConnectionDroppedInboundsService = new InMemoryAgentConnectionDroppedInboundsService();
    }

    protected function reportDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        parent::reportDroppedInbound($agentConnectionDroppedInbound);
        $this->inMemoryAgentConnectionDroppedInboundsService->reportDroppedInbound($agentConnectionDroppedInbound);
    }

    protected function keepDebugDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        parent::keepDebugDroppedInbound($agentConnectionDroppedInbound);
        $this->inMemoryAgentConnectionDroppedInboundsService->rememberDroppedInbound($agentConnectionDroppedInbound);
    }
}
