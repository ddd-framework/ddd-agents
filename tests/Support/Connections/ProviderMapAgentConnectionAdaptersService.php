<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;

/** Answers the adapter a test mapped to the provider, whatever the installation enables; an unmapped provider is refused */
class ProviderMapAgentConnectionAdaptersService extends AgentConnectionAdaptersService
{
    /** @param array<string, AgentConnectionAdapter> $adaptersByProvider */
    public function __construct(array $adaptersByProvider)
    {
        $this->adaptersByProvider = $adaptersByProvider;
    }

    public function getAdapter(string $provider): AgentConnectionAdapter
    {
        if (!isset($this->adaptersByProvider[$provider])) {
            throw new AgentConnectionRefusedException("No adapter is registered for the provider $provider.");
        }
        return $this->adaptersByProvider[$provider];
    }
}
