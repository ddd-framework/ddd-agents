<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionChatConversationsTrait;

/** The chat conversations routes with the signed-in account and the readable connection given by the test */
class ChatConversationsEndpointsBeforeTheSchema
{
    use AdminAgentConnectionChatConversationsTrait;

    public function __construct(public Account $account, public AgentConnection $agentConnection)
    {
    }

    protected function requireConnectionsAccount(): Account
    {
        return $this->account;
    }

    protected function requireReadableConnection(Account $account, int $agentConnectionId): AgentConnection
    {
        return $this->agentConnection;
    }

    protected function mayManageConnection(Account $account, AgentConnection $agentConnection): bool
    {
        return true;
    }
}
