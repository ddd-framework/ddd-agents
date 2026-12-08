<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;

/** Records which channels' running conversations end, without a database */
class SlackColleagueEndRecordingInboundService extends AgentConnectionInboundService
{
    /** @var string[] */
    public array $endedChannelIds = [];

    public function endRunningThreadsOfChannel(AgentConnection $agentConnection, string $channelId): int
    {
        $this->endedChannelIds[] = $channelId;
        return 1;
    }
}
