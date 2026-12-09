<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;

/**
 * The routing of a channel message without a database: one channel address, no running conversation, no linked
 * author; the fixed lines are recorded instead of posted
 */
class SlackColleagueChannelRoutingInboundService extends AgentConnectionInboundService
{
    public ?AgentConnectionAddress $channelAddress = null;

    /** @var string[] */
    public array $postedLines = [];

    public function routeChannelMessage(AgentConnection $agentConnection, AgentConnectionInbound $inbound, ?int $accountId): string
    {
        return $this->handleChannelMessage($agentConnection, $inbound, $accountId);
    }

    public function findAddressOfChannel(AgentConnection $agentConnection, string $channelId): ?AgentConnectionAddress
    {
        return $this->channelAddress;
    }

    public function findRunningThreadsOfExternalThread(AgentConnection $agentConnection, string $channelId, ?string $externalThreadKey, string $scope): AgentConnectionThreads
    {
        return AgentConnectionThreads::newInstance();
    }

    protected function postLine(AgentConnection $agentConnection, AgentConnectionInbound $inbound, string $line): void
    {
        $this->postedLines[] = $line;
    }
}
