<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\SlackWorkspaceAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\TestAgentConnectionSlackWorkspaceService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The name of one channel for the post card: from the cached channel read, else `conversations.info` once and kept;
 * nothing while Slack's wait of a 429 runs; a missing scope or an error answers null and is kept briefly; never counted
 * against the connection.
 */
class AgentConnectionSlackChannelNameTest extends IntegrationTestCase
{
    protected TestAgentConnectionSlackWorkspaceService $workspaceService;

    protected SlackWorkspaceAgentConnectionsService $agentConnectionsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        $this->agentConnectionsService = new SlackWorkspaceAgentConnectionsService();
        $this->replaceService(AgentConnectionsService::class, $this->agentConnectionsService);
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 73;
        $this->agentConnection->provider = AgentConnection::PROVIDER_SLACK;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->workspaceService = new TestAgentConnectionSlackWorkspaceService();
    }

    public function testTheCachedChannelReadNamesTheChannelWithoutACall(): void
    {
        $this->workspaceService->slackAdapter
            ->answer('conversations.list', ['ok' => true, 'channels' => [['id' => 'C1', 'name' => 'support']]])
            ->answer('users.conversations', ['ok' => true, 'channels' => []]);
        $this->workspaceService->readChannels($this->agentConnection);
        $callsBefore = count($this->workspaceService->slackAdapter->getCalledMethods());

        self::assertSame('support', $this->workspaceService->findChannelName($this->agentConnection, 'C1'));
        self::assertCount($callsBefore, $this->workspaceService->slackAdapter->getCalledMethods());
    }

    public function testConversationsInfoIsAskedOnceAndKept(): void
    {
        $this->workspaceService->slackAdapter->answer('conversations.info', ['ok' => true, 'channel' => ['id' => 'C7', 'name' => 'finance']]);

        self::assertSame('finance', $this->workspaceService->findChannelName($this->agentConnection, 'C7'));
        self::assertSame('finance', $this->workspaceService->findChannelName($this->agentConnection, 'C7'));
        self::assertSame(['conversations.info'], $this->workspaceService->slackAdapter->getCalledMethods());
    }

    public function testARateLimitAnswersNullAndNoCallIsMadeWhileTheWaitRuns(): void
    {
        $this->workspaceService->slackAdapter->answerRateLimited('conversations.info', '30');

        self::assertNull($this->workspaceService->findChannelName($this->agentConnection, 'C7'));
        self::assertNull($this->workspaceService->findChannelName($this->agentConnection, 'C8'));
        self::assertSame(['conversations.info'], $this->workspaceService->slackAdapter->getCalledMethods());
        self::assertSame([], $this->agentConnectionsService->recordedProviderFailures, 'a name is no work of the agent');
    }

    public function testAMissingScopeAnswersNullAndIsNotAskedAgainAtOnce(): void
    {
        $this->workspaceService->slackAdapter->answer('conversations.info', ['ok' => false, 'error' => 'missing_scope', 'needed' => 'channels:read']);

        self::assertNull($this->workspaceService->findChannelName($this->agentConnection, 'C7'));
        self::assertNull($this->workspaceService->findChannelName($this->agentConnection, 'C7'));
        self::assertSame(['conversations.info'], $this->workspaceService->slackAdapter->getCalledMethods());
        self::assertSame([], $this->agentConnectionsService->recordedProviderFailures);
    }
}
