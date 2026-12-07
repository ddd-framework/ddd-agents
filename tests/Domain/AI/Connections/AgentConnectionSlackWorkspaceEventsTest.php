<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackChannelsRead;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSlackWorkspaceService;
use DDD\Tests\Agents\Support\Connections\SlackWorkspaceAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\TestAgentConnectionSlackWorkspaceService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The workspace events the channel screen follows: the bot invited into a channel shows there at once with the time of
 * the invitation, the bot leaving takes it out of the pickable channels, another member's join changes nothing, and a
 * renamed or archived channel drops the cached read (an archived released one is marked).
 */
class AgentConnectionSlackWorkspaceEventsTest extends IntegrationTestCase
{
    protected const int CONNECTION_ID = 72;

    protected TestAgentConnectionSlackWorkspaceService $workspaceService;

    protected SlackWorkspaceAgentConnectionsService $agentConnectionsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        $this->agentConnectionsService = new SlackWorkspaceAgentConnectionsService();
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = self::CONNECTION_ID;
        $this->agentConnection->provider = AgentConnection::PROVIDER_SLACK;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->workspaceService = new TestAgentConnectionSlackWorkspaceService();
        $this->workspaceService->slackAdapter
            ->answer('auth.test', ['ok' => true, 'user_id' => 'UBOT', 'user' => 'helper', 'team_id' => 'T1', 'team' => 'Team'])
            ->answer('conversations.list', ['ok' => true, 'channels' => [
                ['id' => 'C1', 'name' => 'support'], ['id' => 'C2', 'name' => 'sales'],
            ]])
            ->answer('users.conversations', ['ok' => true, 'channels' => [['id' => 'C1']]]);
        $this->replaceService(AgentConnectionsService::class, $this->agentConnectionsService);
        $this->replaceService(AgentConnectionSlackWorkspaceService::class, $this->workspaceService);
    }

    public function testTheBotInvitedIntoAChannelIsAMemberAtOnceWithTheTimeOfTheInvitation(): void
    {
        $this->readChannels();
        $outcome = $this->handle($this->membershipEvent('member_joined_channel', 'UBOT', 'C2', 1_800_000_000));

        self::assertSame('bot joined C2', $outcome);
        $channelsRead = $this->readChannels();
        self::assertSame(1, $this->countChannelReads(), 'the cached read was updated, not dropped');
        self::assertTrue($channelsRead->channels->findByChannelId('C2')->botIsMember, 'pickable now');
        self::assertSame(1_800_000_000, $channelsRead->channels->findByChannelId('C2')->botJoinedAt?->getTimestamp());
        self::assertNull($channelsRead->channels->findByChannelId('C1')->botJoinedAt, 'a membership of before the events: not known when');
    }

    public function testAnotherMembersJoinChangesNothing(): void
    {
        $this->readChannels();
        $outcome = $this->handle($this->membershipEvent('member_joined_channel', 'U1', 'C2', 1_800_000_000));

        self::assertSame('ignored: another member', $outcome);
        $channelsRead = $this->readChannels();
        self::assertFalse($channelsRead->channels->findByChannelId('C2')->botIsMember);
        self::assertNull($channelsRead->channels->findByChannelId('C2')->botJoinedAt);
        self::assertSame(1, $this->countChannelReads());
    }

    public function testTheBotLeavingAChannelTakesItOutOfThePickableOnes(): void
    {
        $this->readChannels();
        $this->handle($this->membershipEvent('member_joined_channel', 'UBOT', 'C2', 1_800_000_000));
        $outcome = $this->handle($this->membershipEvent('member_left_channel', 'UBOT', 'C1', 1_800_000_100));

        self::assertSame('bot left C1', $outcome);
        $channelsRead = $this->readChannels();
        self::assertFalse($channelsRead->channels->findByChannelId('C1')->botIsMember);
        self::assertNull($channelsRead->channels->findByChannelId('C1')->botJoinedAt);
        self::assertTrue($channelsRead->channels->findByChannelId('C2')->botIsMember, 'the other channel keeps its join');
    }

    public function testAJoinIntoAChannelTheCachedReadDoesNotHoldDropsTheRead(): void
    {
        $this->readChannels();
        $this->handle($this->membershipEvent('member_joined_channel', 'UBOT', 'G7', 1_800_000_000));
        $this->readChannels();
        self::assertSame(2, $this->countChannelReads(), 'a private channel the read could not see: asked again');
    }

    public function testARenamedOrArchivedChannelDropsTheCachedReadAndAnArchivedReleaseIsMarked(): void
    {
        $this->readChannels();
        $renamed = $this->workspaceChange(AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_CHANGED, 'C2');
        self::assertStringStartsWith('channel list changed', $this->handle($renamed));
        $this->readChannels();
        self::assertSame(2, $this->countChannelReads());

        $agentConnectionAddress = AgentConnectionAddress::newInstance();
        $agentConnectionAddress->id = 1;
        $agentConnectionAddress->externalAddress = 'C1';
        $agentConnectionAddress->displayName = '#support';
        $this->agentConnectionsService->addresses->add($agentConnectionAddress);
        $this->handle($this->workspaceChange(AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_ARCHIVED, 'C1'));
        // Slack leaves an archived channel out of the read now
        $this->workspaceService->slackAdapter->answer('conversations.list', ['ok' => true, 'channels' => [['id' => 'C2', 'name' => 'sales']]]);
        $channelsRead = $this->readChannels();
        self::assertSame(3, $this->countChannelReads());
        self::assertTrue($channelsRead->channels->findByChannelId('C1')->isArchived, 'the released channel stays, marked archived');
        self::assertFalse($channelsRead->channels->findByChannelId('C2')->isArchived);

        $this->handle($this->workspaceChange(AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_UNARCHIVED, 'C1'));
        self::assertFalse($this->readChannels()->channels->findByChannelId('C1')->isArchived);
    }

    protected function readChannels(): AgentConnectionSlackChannelsRead
    {
        return $this->workspaceService->readChannels($this->agentConnection);
    }

    protected function handle(AgentConnectionInbound $inbound): string
    {
        /** @var AgentConnectionInboundService $agentConnectionInboundService */
        $agentConnectionInboundService = static::getContainer()->get(AgentConnectionInboundService::class);
        return $agentConnectionInboundService->handle($this->agentConnection, $inbound);
    }

    protected function membershipEvent(string $eventType, string $userId, string $channelId, int $eventTime): AgentConnectionInbound
    {
        $inbounds = SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev' . $eventTime, 'team_id' => 'T1', 'event_time' => $eventTime, 'event' => [
            'type' => $eventType, 'user' => $userId, 'channel' => $channelId,
        ]]);
        return $inbounds[0];
    }

    protected function workspaceChange(string $workspaceChange, string $channelId): AgentConnectionInbound
    {
        $inbound = new AgentConnectionInbound();
        $inbound->kind = AgentConnectionInbound::KIND_WORKSPACE_CHANGE;
        $inbound->workspaceChange = $workspaceChange;
        $inbound->channelId = $channelId;
        return $inbound;
    }

    protected function countChannelReads(): int
    {
        return count(array_filter($this->workspaceService->slackAdapter->getCalledMethods(), static fn (string $method): bool => $method === 'conversations.list'));
    }
}
