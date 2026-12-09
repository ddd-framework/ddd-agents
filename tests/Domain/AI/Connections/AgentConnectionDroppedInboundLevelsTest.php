<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDroppedInboundsService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDroppedInboundsService;
use DDD\Tests\Agents\Support\Connections\InMemoryListDroppedInboundDispatchService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Every drop reaches the list of recent drops with its level: a bot's message and the agent's own post as `debug`, a
 * message a person posted through another app (a `bot_id` with a user that is not the agent's bot user, an app that
 * is not the agent's) as `warning` with the adapter reason BOT_MESSAGE_WITH_PERSON, still dropped. The record says who
 * posted it (bot id, app, own app, user present, own bot user, subtype) and never the text, the author's id or the
 * channel. A flood of debug drops never pushes a warning out of the list.
 */
class AgentConnectionDroppedInboundLevelsTest extends UnitTestCase
{
    public const string AGENT_USER_ID = 'UAGENT';

    public const string PERSON_USER_ID = 'UPERSON5';

    public const string CHANNEL_ID = 'CSECRET1';

    public const string SECRET_TEXT = 'the secret plan';

    /** @return array<string, mixed> an Events API body of one event of workspace T1, sent to the agent's app A1 */
    protected static function buildEventCallback(array $event): array
    {
        return [
            'type' => 'event_callback', 'event_id' => 'Ev' . md5(json_encode($event) ?: ''), 'team_id' => 'T1', 'api_app_id' => 'A1',
            'authorizations' => [['is_bot' => true, 'user_id' => self::AGENT_USER_ID, 'team_id' => 'T1']],
            'event' => $event,
        ];
    }

    protected static function buildDispatch(): InMemoryListDroppedInboundDispatchService
    {
        $dispatchService = new InMemoryListDroppedInboundDispatchService();
        $dispatchService->systemConnection = AgentConnection::newInstance();
        $dispatchService->systemConnection->externalAccountId = 'T1';
        return $dispatchService;
    }

    protected static function dispatchEvent(InMemoryListDroppedInboundDispatchService $dispatchService, array $event): void
    {
        $dispatchService->dispatchInbounds(AgentConnection::PROVIDER_SLACK, SlackAgentConnectionAdapter::parsePayload(self::buildEventCallback($event)), AgentConnectionsConfiguration::SLACK_INBOUND_EVENTS_API);
    }

    /** @return array<string, mixed> a channel message of a person posted through app `$appId` with their user token */
    protected static function buildPersonThroughAppEvent(string $appId, string $timestamp): array
    {
        return ['type' => 'message', 'channel' => self::CHANNEL_ID, 'channel_type' => 'channel', 'bot_id' => 'B9', 'app_id' => $appId,
            'user' => self::PERSON_USER_ID, 'text' => self::SECRET_TEXT, 'ts' => $timestamp];
    }

    public function testABotMessageLandsInTheListAsDebug(): void
    {
        $dispatchService = self::buildDispatch();
        self::dispatchEvent($dispatchService, ['type' => 'message', 'subtype' => 'bot_message', 'channel' => self::CHANNEL_ID, 'channel_type' => 'channel',
            'bot_id' => 'B1', 'app_id' => 'A7', 'text' => self::SECRET_TEXT, 'ts' => '1.1']);

        $droppedInboundsService = $dispatchService->inMemoryAgentConnectionDroppedInboundsService;
        self::assertSame([], $droppedInboundsService->loggedWarnings);
        self::assertCount(1, $droppedInboundsService->storedDrops);
        $storedDrop = $droppedInboundsService->storedDrops[0];
        self::assertSame(AgentConnectionDroppedInbound::LEVEL_DEBUG, $storedDrop['level']);
        self::assertSame(AgentConnectionInbound::IGNORED_BOT_MESSAGE, $storedDrop['ignoredReason']);
        self::assertTrue($storedDrop['hasBotId']);
        self::assertSame('A7', $storedDrop['appId']);
        self::assertFalse($storedDrop['hasUser']);
        self::assertFalse($storedDrop['isOwnApp']);
        self::assertFalse($storedDrop['isOwnBotUser']);
        self::assertSame('bot_message', $storedDrop['subtype']);
    }

    public function testAPersonPostingThroughAnotherAppWarnsAndStaysDropped(): void
    {
        $dispatchService = self::buildDispatch();
        self::dispatchEvent($dispatchService, self::buildPersonThroughAppEvent('A9', '2.1'));

        self::assertCount(1, $dispatchService->reportedDrops);
        self::assertSame([], $dispatchService->keptDebugDrops);
        $droppedInboundsService = $dispatchService->inMemoryAgentConnectionDroppedInboundsService;
        self::assertCount(1, $droppedInboundsService->loggedWarnings);
        self::assertStringContainsString('(BOT_MESSAGE_WITH_PERSON)', $droppedInboundsService->loggedWarnings[0]->getMessage());
        $storedDrop = $droppedInboundsService->storedDrops[0];
        self::assertSame(AgentConnectionDroppedInbound::LEVEL_WARNING, $storedDrop['level']);
        self::assertSame(AgentConnectionDroppedInbound::REASON_IGNORED, $storedDrop['reason']);
        self::assertSame(AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON, $storedDrop['ignoredReason']);
        self::assertTrue($storedDrop['hasBotId']);
        self::assertSame('A9', $storedDrop['appId']);
        self::assertSame('A1', $storedDrop['providerAppId']);
        self::assertTrue($storedDrop['hasUser']);
        self::assertFalse($storedDrop['isOwnApp']);
        self::assertFalse($storedDrop['isOwnBotUser']);

        $inbound = SlackAgentConnectionAdapter::parsePayload(self::buildEventCallback(self::buildPersonThroughAppEvent('A9', '2.2')))->first();
        self::assertSame(AgentConnectionInbound::KIND_IGNORED, $inbound?->kind, 'still dropped: only its visibility changes');
    }

    public function testTheAgentsOwnPostStaysDebugAndNeverWarns(): void
    {
        $dispatchService = self::buildDispatch();
        $ownPosts = [
            'through its app' => ['type' => 'message', 'channel' => self::CHANNEL_ID, 'channel_type' => 'channel', 'bot_id' => 'BAGENT', 'app_id' => 'A1',
                'user' => self::AGENT_USER_ID, 'text' => 'x', 'ts' => '3.1'],
            'without an app id' => ['type' => 'message', 'channel' => self::CHANNEL_ID, 'channel_type' => 'channel', 'bot_id' => 'BAGENT',
                'user' => self::AGENT_USER_ID, 'text' => 'x', 'ts' => '3.2'],
            'as its bot user only' => ['type' => 'message', 'channel' => self::CHANNEL_ID, 'channel_type' => 'channel', 'user' => self::AGENT_USER_ID, 'text' => 'x', 'ts' => '3.3'],
            'a person through the agent\'s app' => self::buildPersonThroughAppEvent('A1', '3.4'),
        ];
        foreach ($ownPosts as $ownPost) {
            self::dispatchEvent($dispatchService, $ownPost);
        }

        $droppedInboundsService = $dispatchService->inMemoryAgentConnectionDroppedInboundsService;
        self::assertSame([], $droppedInboundsService->loggedWarnings);
        self::assertSame([], $dispatchService->reportedDrops);
        self::assertCount(4, $droppedInboundsService->storedDrops);
        foreach ($droppedInboundsService->storedDrops as $storedDrop) {
            self::assertSame(AgentConnectionDroppedInbound::LEVEL_DEBUG, $storedDrop['level']);
            self::assertSame(AgentConnectionInbound::IGNORED_BOT_MESSAGE, $storedDrop['ignoredReason']);
        }
        // newest first: the person through the agent's own app, then the three posts of the agent
        self::assertTrue($droppedInboundsService->storedDrops[0]['isOwnApp']);
        self::assertFalse($droppedInboundsService->storedDrops[0]['isOwnBotUser']);
        self::assertTrue($droppedInboundsService->storedDrops[3]['isOwnApp']);
        self::assertTrue($droppedInboundsService->storedDrops[3]['isOwnBotUser']);
        self::assertTrue($droppedInboundsService->storedDrops[1]['isOwnBotUser']);
    }

    public function testTheRateLimitGroupsByTheAppThePostCameThrough(): void
    {
        $dispatchService = self::buildDispatch();
        self::dispatchEvent($dispatchService, self::buildPersonThroughAppEvent('A9', '6.1'));
        self::dispatchEvent($dispatchService, self::buildPersonThroughAppEvent('A9', '6.2'));
        self::dispatchEvent($dispatchService, self::buildPersonThroughAppEvent('A8', '6.3'));

        $droppedInboundsService = $dispatchService->inMemoryAgentConnectionDroppedInboundsService;
        self::assertCount(3, $dispatchService->reportedDrops);
        self::assertCount(2, $droppedInboundsService->loggedWarnings, 'one chatty app is one group; another app still warns');
        self::assertCount(3, $droppedInboundsService->storedDrops, 'every drop stays in the list');

        $firstDrop = $dispatchService->reportedDrops[0];
        self::assertSame($firstDrop->buildIssuesGroupKey(), $dispatchService->reportedDrops[1]->buildIssuesGroupKey());
        self::assertNotSame($firstDrop->buildIssuesGroupKey(), $dispatchService->reportedDrops[2]->buildIssuesGroupKey());
        self::assertStringEndsWith('|app=A9', $firstDrop->buildIssuesGroupKey());

        $otherDrop = new AgentConnectionDroppedInbound();
        $otherDrop->provider = 'SLACK';
        $otherDrop->reason = AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION;
        $otherDrop->externalAccountId = 'T1';
        $otherDrop->appId = 'A9';
        self::assertSame('SLACK|NO_SYSTEM_CONNECTION||T1', $otherDrop->buildIssuesGroupKey(), 'the groups of the other reasons stay as they were');
    }

    public function testADeliveryThatNamesNeitherTheAgentsBotUserNorItsAppNeverWarns(): void
    {
        $payload = self::buildEventCallback(self::buildPersonThroughAppEvent('A9', '7.1'));
        unset($payload['api_app_id'], $payload['authorizations']);

        $inbound = SlackAgentConnectionAdapter::parsePayload($payload)->first();
        self::assertSame(AgentConnectionInbound::KIND_IGNORED, $inbound?->kind);
        self::assertSame(AgentConnectionInbound::IGNORED_BOT_MESSAGE, $inbound->ignoredReason, 'the agent\'s own post cannot be ruled out');
    }

    public function testWarningsSurviveAFloodOfDebugDrops(): void
    {
        $droppedInboundsService = new InMemoryAgentConnectionDroppedInboundsService();
        for ($warningNumber = 1; $warningNumber <= 3; $warningNumber++) {
            $warningDrop = new AgentConnectionDroppedInbound();
            $warningDrop->provider = 'SLACK';
            $warningDrop->reason = AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION;
            $warningDrop->eventType = 'app_mention';
            $warningDrop->externalAccountId = 'TW' . $warningNumber;
            $droppedInboundsService->reportDroppedInbound($warningDrop);
        }
        $floodSize = AgentConnectionDroppedInboundsService::MAXIMUM_KEPT_DROPS * 3;
        for ($debugNumber = 1; $debugNumber <= $floodSize; $debugNumber++) {
            $debugDrop = new AgentConnectionDroppedInbound();
            $debugDrop->provider = 'SLACK';
            $debugDrop->reason = AgentConnectionDroppedInbound::REASON_IGNORED;
            $debugDrop->ignoredReason = AgentConnectionInbound::IGNORED_SUBTYPE;
            $debugDrop->eventType = 'message:message_changed';
            $debugDrop->externalAccountId = 'TD' . $debugNumber;
            $debugDrop->level = AgentConnectionDroppedInbound::LEVEL_DEBUG;
            $droppedInboundsService->rememberDroppedInbound($debugDrop);
        }

        self::assertCount(AgentConnectionDroppedInboundsService::MAXIMUM_KEPT_DROPS, $droppedInboundsService->storedDrops);
        $warnings = $droppedInboundsService->findRecentDroppedInbounds(AgentConnectionDroppedInboundsService::MAXIMUM_KEPT_DROPS, AgentConnectionDroppedInbound::LEVEL_WARNING);
        $warningWorkspaces = [];
        foreach ($warnings->getElements() as $warning) {
            $warningWorkspaces[] = $warning->externalAccountId;
        }
        self::assertSame(['TW3', 'TW2', 'TW1'], $warningWorkspaces);
        $debugDrops = $droppedInboundsService->findRecentDroppedInbounds(AgentConnectionDroppedInboundsService::MAXIMUM_KEPT_DROPS, AgentConnectionDroppedInbound::LEVEL_DEBUG);
        self::assertSame(AgentConnectionDroppedInboundsService::MAXIMUM_KEPT_DROPS - 3, $debugDrops->count());
        self::assertSame('TD' . $floodSize, $debugDrops->first()?->externalAccountId, 'the newest debug drops stay');
        self::assertSame('TD' . $floodSize, $droppedInboundsService->findRecentDroppedInbounds(1)->first()?->externalAccountId, 'newest first across both levels');
    }

    public function testADocumentWithoutALevelReadsAsAWarning(): void
    {
        $droppedInboundsService = new InMemoryAgentConnectionDroppedInboundsService();
        $droppedInboundsService->storedDrops = [['droppedAt' => '2026-12-01 10:00:00', 'provider' => 'SLACK', 'reason' => 'NO_SYSTEM_CONNECTION', 'eventType' => 'app_mention']];

        $recentDrop = $droppedInboundsService->findRecentDroppedInbounds(5, AgentConnectionDroppedInbound::LEVEL_WARNING)->first();
        self::assertSame(AgentConnectionDroppedInbound::LEVEL_WARNING, $recentDrop?->level);
        self::assertFalse($recentDrop->hasBotId);
        self::assertNull($recentDrop->appId);
    }

    public function testNoTextNoUserIdAndNoChannelReachTheRecords(): void
    {
        $dispatchService = self::buildDispatch();
        self::dispatchEvent($dispatchService, self::buildPersonThroughAppEvent('A9', '5.1'));
        self::dispatchEvent($dispatchService, self::buildPersonThroughAppEvent('A1', '5.2'));
        self::dispatchEvent($dispatchService, ['type' => 'message', 'subtype' => 'message_changed', 'channel' => self::CHANNEL_ID, 'ts' => '5.3',
            'message' => ['user' => self::PERSON_USER_ID, 'text' => self::SECRET_TEXT, 'ts' => '5.0']]);

        $droppedInboundsService = $dispatchService->inMemoryAgentConnectionDroppedInboundsService;
        self::assertCount(3, $droppedInboundsService->storedDrops);
        $recordsText = json_encode($droppedInboundsService->storedDrops) . "\n" . json_encode($droppedInboundsService->loggedWarningContexts);
        foreach ($droppedInboundsService->loggedWarnings as $loggedWarning) {
            $recordsText .= "\n" . $loggedWarning->getMessage();
        }
        foreach ([self::SECRET_TEXT, self::PERSON_USER_ID, self::AGENT_USER_ID, self::CHANNEL_ID] as $content) {
            self::assertStringNotContainsString($content, $recordsText);
        }
    }
}
