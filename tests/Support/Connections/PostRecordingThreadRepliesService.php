<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;

/** The thread replies without a database that keep nothing after a post (no transcript row, no read-along) */
class PostRecordingThreadRepliesService extends RecordingThreadRepliesService
{
    protected function recordAgentPost(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread, AgentConnectionChatPost $chatPost, ?string $postedMessageId, ?int $conversationMessageIndex = null): void
    {
    }
}
