<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatConversationsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionChatConversationsTrait;
use DDD\Tests\Agents\Support\Connections\ThreadOfConnectionChatConversationsServiceDouble;

/**
 * A controller that mounts the chat conversations trait for the read-only transcript's routes: the signed-in account,
 * the host's access hook (refuses when the test says so), a readable connection, an applied chat schema and the chat
 * conversation the test scripts.
 */
class AdminAgentConnectionChatTranscriptReadsFixtureController
{
    use AdminAgentConnectionChatConversationsTrait;

    public bool $accessAllowed = true;

    public int $accessHookCalls = 0;

    public ThreadOfConnectionChatConversationsServiceDouble $chatConversationsService;

    public function __construct(public Account $signedInAccount, public AgentConnection $agentConnection)
    {
        $this->chatConversationsService = new ThreadOfConnectionChatConversationsServiceDouble();
    }

    protected function throwForbiddenUnlessConnectionsAccessAllowed(): void
    {
        $this->accessHookCalls++;
        if (!$this->accessAllowed) {
            throw new ForbiddenException('Not for this account.');
        }
    }

    protected function requireConnectionsAccount(): Account
    {
        $this->throwForbiddenUnlessConnectionsAccessAllowed();
        return $this->signedInAccount;
    }

    protected function requireReadableConnection(Account $account, int $agentConnectionId): AgentConnection
    {
        return $this->agentConnection;
    }

    protected function findChatConversationsSchemaMissingReason(): ?string
    {
        return null;
    }

    protected function getChatConversationsServiceOfEndpoints(): AgentConnectionChatConversationsService
    {
        return $this->chatConversationsService;
    }
}
