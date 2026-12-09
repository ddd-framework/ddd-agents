<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundDispatchService;

/**
 * The inbound dispatch without a database or adapters: the workspace's system connection is set by the test, log lines
 * and the drops (warnings and debug drops) are recorded
 */
class RecordingDroppedInboundDispatchService extends AgentConnectionInboundDispatchService
{
    public ?AgentConnection $systemConnection = null;

    /** @var string[] */
    public array $loggedLines = [];

    /** @var AgentConnectionDroppedInbound[] the drops reported as warnings, in their order (a list kept by the test) */
    public array $reportedDrops = [];

    /** @var AgentConnectionDroppedInbound[] the debug drops kept for the list of recent drops, in their order (a list kept by the test) */
    public array $keptDebugDrops = [];

    /** Without the adapter lookup (the adapters are off in the test kernel): the payload is parsed by the Slack parser */
    public function acceptSocketModePayload(string $provider, array $payload): ?string
    {
        return $this->dispatchInbounds($provider, SlackAgentConnectionAdapter::parsePayload($payload));
    }

    protected function findSystemConnectionOfInbound(string $provider, AgentConnectionInbound $inbound): ?AgentConnection
    {
        return $this->systemConnection !== null && $this->systemConnection->externalAccountId === $inbound->externalAccountId ? $this->systemConnection : null;
    }

    protected function logDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        $this->loggedLines[] = $agentConnectionDroppedInbound->describe();
    }

    /** Recorded instead of the issues log and the cache */
    protected function reportDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        $this->reportedDrops[] = $agentConnectionDroppedInbound;
    }

    /** Recorded instead of the cache */
    protected function keepDebugDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        $this->keptDebugDrops[] = $agentConnectionDroppedInbound;
    }

    protected function findSystemConnectionWorkspacesOfStage(string $provider): array
    {
        return $this->systemConnection !== null ? [(string)$this->systemConnection->externalAccountId] : [];
    }
}
