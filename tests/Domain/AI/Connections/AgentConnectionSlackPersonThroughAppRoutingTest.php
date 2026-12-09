<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\SlackColleagueChannelRoutingInboundService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A person's post through another app is routed like any message of that person: the channel's behaviour decides
 * (READ_WHEN_ASKED reads nothing without a mention), a mention of an unlinked author gets the fixed line.
 */
class AgentConnectionSlackPersonThroughAppRoutingTest extends UnitTestCase
{
    public const string AGENT_USER_ID = 'U0AGENT';

    public const string PERSON_USER_ID = 'U0PERSON';

    protected function parsePersonThroughApp(string $text, string $timestamp): AgentConnectionInbound
    {
        $inbound = SlackAgentConnectionAdapter::parsePayload([
            'type' => 'event_callback', 'event_id' => 'Ev' . $timestamp, 'team_id' => 'T1', 'api_app_id' => 'A0AGENT',
            'authorizations' => [['is_bot' => true, 'user_id' => self::AGENT_USER_ID]],
            'event' => ['type' => 'message', 'channel' => 'C0CHAN', 'channel_type' => 'channel', 'ts' => $timestamp, 'text' => $text,
                'bot_id' => 'B0APP', 'app_id' => 'A0OTHER', 'user' => self::PERSON_USER_ID],
        ])->first();
        self::assertInstanceOf(AgentConnectionInbound::class, $inbound);
        return $inbound;
    }

    protected function buildRoutingService(string $behaviour): SlackColleagueChannelRoutingInboundService
    {
        $routingService = new SlackColleagueChannelRoutingInboundService();
        $routingService->channelAddress = AgentConnectionAddress::newInstance();
        $routingService->channelAddress->externalAddress = 'C0CHAN';
        $routingService->channelAddress->behaviour = $behaviour;
        return $routingService;
    }

    public function testWithoutAMentionAReadWhenAskedChannelGivesNoAnswer(): void
    {
        $routingService = $this->buildRoutingService(AgentConnectionAddress::BEHAVIOUR_READ_WHEN_ASKED);
        $outcome = $routingService->routeChannelMessage(AgentConnection::newInstance(), $this->parsePersonThroughApp('deploy finished', '1.1'), null);

        self::assertSame('not addressed: not read', $outcome);
        self::assertSame([], $routingService->postedLines);
    }

    public function testAMentionOfAnUnlinkedPersonGetsTheFixedLineLikeAnyPerson(): void
    {
        $routingService = $this->buildRoutingService(AgentConnectionAddress::BEHAVIOUR_READ_WHEN_ASKED);
        $outcome = $routingService->routeChannelMessage(AgentConnection::newInstance(), $this->parsePersonThroughApp('<@' . self::AGENT_USER_ID . '> status?', '1.2'), null);

        self::assertSame('unknown author: fixed line', $outcome);
        self::assertCount(1, $routingService->postedLines);
    }

    public function testTheFixedLineAnswersAnUnlinkedAuthorThroughAnAppOncePerHourSoTwoBotsNeverAnswerEachOther(): void
    {
        $routingService = $this->buildRoutingService(AgentConnectionAddress::BEHAVIOUR_READ_WHEN_ASKED);
        $routingService->routeChannelMessage(AgentConnection::newInstance(), $this->parsePersonThroughApp('<@' . self::AGENT_USER_ID . '> status?', '1.3'), null);
        $outcome = $routingService->routeChannelMessage(AgentConnection::newInstance(), $this->parsePersonThroughApp('<@' . self::AGENT_USER_ID . '> status again?', '1.4'), null);

        self::assertSame('unknown author through an app: fixed line already sent this hour', $outcome);
        self::assertCount(1, $routingService->postedLines);
    }
}
