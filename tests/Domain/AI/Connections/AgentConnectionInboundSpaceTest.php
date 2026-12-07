<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The space a conversation from a chat thread works in, by default: the space that owns the system connection when
 * the speaking account is a member of it; account level for a connection the host owns, for a non-member and for an
 * account's own connection.
 */
class AgentConnectionInboundSpaceTest extends IntegrationTestCase
{
    protected const int AGENT_SPACE_ID = 13;
    protected const int MEMBER_ACCOUNT_ID = 5;
    protected const int OTHER_ACCOUNT_ID = 6;

    protected AgentConnectionInboundService $inboundService;

    protected function setUp(): void
    {
        $agentConnectionsService = new InMemoryAgentConnectionsService();
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::AGENT_SPACE_ID];
        $this->replaceService(AgentConnectionsService::class, $agentConnectionsService);
        $this->inboundService = new class extends AgentConnectionInboundService {
            public function __construct()
            {
            }

            protected function findAgentSpaceIgnoringRights(int $agentSpaceId): ?AgentSpace
            {
                $agentSpace = AgentSpace::newInstance();
                $agentSpace->id = $agentSpaceId;
                return $agentSpace;
            }
        };
    }

    public function testAMemberSpeaksInTheSpaceThatOwnsTheConnection(): void
    {
        $agentSpace = $this->inboundService->findAgentSpaceForInboundConversation($this->buildAccount(self::MEMBER_ACCOUNT_ID), $this->buildConnection(self::AGENT_SPACE_ID), 'C1');
        self::assertSame(self::AGENT_SPACE_ID, $agentSpace?->id);
    }

    public function testANonMemberSpeaksAtAccountLevel(): void
    {
        self::assertNull($this->inboundService->findAgentSpaceForInboundConversation($this->buildAccount(self::OTHER_ACCOUNT_ID), $this->buildConnection(self::AGENT_SPACE_ID), 'C1'));
    }

    public function testAConnectionTheHostOwnsKeepsAccountLevel(): void
    {
        self::assertNull($this->inboundService->findAgentSpaceForInboundConversation($this->buildAccount(self::MEMBER_ACCOUNT_ID), $this->buildConnection(null), 'C1'));
    }

    public function testAnAccountsOwnConnectionKeepsAccountLevel(): void
    {
        $agentConnection = $this->buildConnection(self::AGENT_SPACE_ID);
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        self::assertNull($this->inboundService->findAgentSpaceForInboundConversation($this->buildAccount(self::MEMBER_ACCOUNT_ID), $agentConnection, 'C1'));
    }

    protected function buildConnection(?int $owningAgentSpaceId): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 90;
        $agentConnection->provider = AgentConnection::PROVIDER_SLACK;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $agentConnection->agentSpaceId = $owningAgentSpaceId;
        return $agentConnection;
    }

    protected function buildAccount(int $accountId): Account
    {
        $account = new Account();
        $account->id = $accountId;
        return $account;
    }
}
