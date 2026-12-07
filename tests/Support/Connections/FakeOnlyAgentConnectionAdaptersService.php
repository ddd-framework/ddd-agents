<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;

/** Every provider answers with the FAKE adapter, whatever the installation enables (a gate test without configuration) */
class FakeOnlyAgentConnectionAdaptersService extends AgentConnectionAdaptersService
{
    public function getAdapter(string $provider): AgentConnectionAdapter
    {
        return $this->adaptersByProvider[$provider] ??= new FakeAgentConnectionAdapter();
    }
}
