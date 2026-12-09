<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatMessages;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * Capability CHAT, optional beside {@see ChatAgentConnectionAdapter}: the recent top-level messages of a channel (its
 * history without the replies inside threads). Read by `readChatThread` without a `threadId` and for the context of a
 * new top-level chat conversation ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionInboundService}). An adapter
 * without it reads threads only.
 */
interface ChatChannelHistoryAgentConnectionAdapter
{
    /**
     * The newest top-level messages of `$channelId`, at most `$maximumMessages`, OLDEST FIRST. `$beforeMessageId`
     * (exclusive) ends the window before one message (the one that opened a conversation); `$notBefore` starts it.
     * A top-level message with replies names its thread in `threadId` and the count in `replyCount`.
     */
    public function readChatChannelHistory(string $channelId, int $maximumMessages, ?string $beforeMessageId = null, ?DateTime $notBefore = null): AgentConnectionChatMessages;
}
