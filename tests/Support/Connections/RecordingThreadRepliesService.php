<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Services\Connections\Adapters\ChatAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadRepliesService;

/** The thread replies without a database: the connections in memory, a given chat adapter and the conversation's messages */
class RecordingThreadRepliesService extends AgentConnectionThreadRepliesService
{
    public BoardAgentConnectionsService $boardConnectionsService;

    public AIConversationMessages $conversationMessages;

    public int $answersOwedAgain = 0;

    public function __construct(public ?ChatAgentConnectionAdapter $chatAdapter)
    {
        $this->boardConnectionsService = new BoardAgentConnectionsService();
        $this->conversationMessages = new AIConversationMessages();
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->boardConnectionsService;
    }

    protected function findChatAdapterOfConnection(AgentConnection $agentConnection): ?ChatAgentConnectionAdapter
    {
        return $this->chatAdapter;
    }

    protected function findNewestMessagesOfConversation(AIConversation $conversation): AIConversationMessages
    {
        return $this->conversationMessages;
    }

    protected function isBlockedByEvalOutboundGuard(AIConversation $conversation, AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread): bool
    {
        return false;
    }

    protected function markAnswerOwedAgain(AgentConnectionThread $agentConnectionThread): void
    {
        $this->answersOwedAgain++;
    }

    protected function updateThread(string $setAndWhereClause, array $parameters): int
    {
        return 1;
    }
}
