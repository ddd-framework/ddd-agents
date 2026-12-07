<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;

/** Answers one adapter for every provider (no configuration of the adapters needed) */
class FixedAdapterAgentConnectionAdaptersService extends AgentConnectionAdaptersService
{
    public function __construct(public AgentConnectionAdapter $agentConnectionAdapter)
    {
    }

    public function getAdapter(string $provider): AgentConnectionAdapter
    {
        return $this->agentConnectionAdapter;
    }
}
