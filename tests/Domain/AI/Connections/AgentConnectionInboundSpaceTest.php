<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The space a conversation from a chat thread works in, by default: for a direct message with the bot, the space that
 * owns the system connection when the speaking account is a member of it; a channel mention or reply stays at account
 * level (its readers are not the space's members), as do a connection the host owns, a non-member and an account's
 * own connection.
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

            public function findSpaceOfNewThread(Account $account, AgentConnection $agentConnection, string $kind): ?AgentSpace
            {
                $inbound = new AgentConnectionInbound();
                $inbound->kind = $kind;
                $inbound->channelId = 'C1';
                return $this->findAgentSpaceForNewThread($account, $agentConnection, $inbound);
            }

            protected function findAgentSpaceIgnoringRights(int $agentSpaceId): ?AgentSpace
            {
                $agentSpace = AgentSpace::newInstance();
                $agentSpace->id = $agentSpaceId;
                return $agentSpace;
            }
        };
    }

    public function testAMembersDirectMessageWorksInTheSpaceThatOwnsTheConnection(): void
    {
        $agentSpace = $this->inboundService->findSpaceOfNewThread($this->buildAccount(self::MEMBER_ACCOUNT_ID), $this->buildConnection(self::AGENT_SPACE_ID), AgentConnectionInbound::KIND_DIRECT_MESSAGE);
        self::assertSame(self::AGENT_SPACE_ID, $agentSpace?->id);
    }

    public function testAMembersChannelMentionOrReplyStaysAtAccountLevel(): void
    {
        foreach ([AgentConnectionInbound::KIND_MENTION, AgentConnectionInbound::KIND_MESSAGE] as $kind) {
            self::assertNull($this->inboundService->findSpaceOfNewThread($this->buildAccount(self::MEMBER_ACCOUNT_ID), $this->buildConnection(self::AGENT_SPACE_ID), $kind), $kind);
        }
        self::assertNull($this->inboundService->findAgentSpaceForInboundConversation($this->buildAccount(self::MEMBER_ACCOUNT_ID), $this->buildConnection(self::AGENT_SPACE_ID), 'C1'), 'asked without an event: account level');
    }

    public function testANonMembersDirectMessageStaysAtAccountLevel(): void
    {
        self::assertNull($this->inboundService->findSpaceOfNewThread($this->buildAccount(self::OTHER_ACCOUNT_ID), $this->buildConnection(self::AGENT_SPACE_ID), AgentConnectionInbound::KIND_DIRECT_MESSAGE));
    }

    public function testAConnectionTheHostOwnsKeepsAccountLevel(): void
    {
        self::assertNull($this->inboundService->findSpaceOfNewThread($this->buildAccount(self::MEMBER_ACCOUNT_ID), $this->buildConnection(null), AgentConnectionInbound::KIND_DIRECT_MESSAGE));
    }

    public function testAnAccountsOwnConnectionKeepsAccountLevel(): void
    {
        $agentConnection = $this->buildConnection(self::AGENT_SPACE_ID);
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        self::assertNull($this->inboundService->findSpaceOfNewThread($this->buildAccount(self::MEMBER_ACCOUNT_ID), $agentConnection, AgentConnectionInbound::KIND_DIRECT_MESSAGE));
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
