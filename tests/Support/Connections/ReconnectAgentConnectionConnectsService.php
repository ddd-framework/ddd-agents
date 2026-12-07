<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;
use DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionCredentialSetsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\LockCache\InMemoryAgentConnectionCredentialSetsService;

/** The completion of a consent on in-memory rows, secrets and audit, with one adapter for every provider */
class ReconnectAgentConnectionConnectsService extends AgentConnectionConnectsService
{
    public function __construct(
        public ReconnectAgentConnectionsService $reconnectAgentConnectionsService,
        public FixedAdapterAgentConnectionAdaptersService $fixedAdapterAgentConnectionAdaptersService,
        public InMemoryAgentConnectionCredentialSetsService $inMemoryAgentConnectionCredentialSetsService,
        public RecordingAgentConnectionActionsService $recordingAgentConnectionActionsService
    ) {
    }

    public function buildRedirectUri(string $provider): string
    {
        return 'https://agents.example/connect/' . strtolower($provider);
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->reconnectAgentConnectionsService;
    }

    protected function getAdaptersService(): AgentConnectionAdaptersService
    {
        return $this->fixedAdapterAgentConnectionAdaptersService;
    }

    protected function getCredentialSetsService(): AgentConnectionCredentialSetsService
    {
        return $this->inMemoryAgentConnectionCredentialSetsService;
    }

    protected function getActionsService(): AgentConnectionActionsService
    {
        return $this->recordingAgentConnectionActionsService;
    }

    protected function getAgentConnectionCredentialSetsService(): AgentConnectionCredentialSetsService
    {
        return $this->inMemoryAgentConnectionCredentialSetsService;
    }
}
