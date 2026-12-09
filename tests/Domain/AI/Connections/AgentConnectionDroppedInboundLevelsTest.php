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
 * Every drop reaches the list of recent drops with its level: a pure bot post and the agent's own post as `debug`
 * (BOT_MESSAGE). A message a person posted through another app (a `bot_id` with a user that is a person, an app that
 * is not the agent's) is no drop since 0.40.2: it is read as that person's message. A record of 0.40.1 with the reason
 * BOT_MESSAGE_WITH_PERSON still reads as a warning. The record says who posted it (bot id, app, own app, user present,
 * own bot user, subtype) and never the text, the author's id or the channel. A flood of debug drops never pushes a
 * warning out of the list.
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

    public function testAPersonPostingThroughAnotherAppIsReadAsThatPerson(): void
    {
        $dispatchService = self::buildDispatch();
        self::dispatchEvent($dispatchService, self::buildPersonThroughAppEvent('A9', '2.1'));

        self::assertSame([], $dispatchService->reportedDrops);
        self::assertSame([], $dispatchService->keptDebugDrops);
        self::assertSame([], $dispatchService->inMemoryAgentConnectionDroppedInboundsService->storedDrops, 'no drop at all');

        $inbound = SlackAgentConnectionAdapter::parsePayload(self::buildEventCallback(self::buildPersonThroughAppEvent('A9', '2.2')))->first();
        self::assertSame(AgentConnectionInbound::KIND_MESSAGE, $inbound?->kind);
        self::assertNull($inbound->ignoredReason);
        self::assertSame(self::PERSON_USER_ID, $inbound->externalUserId, 'the person is the author: the same account link');
        self::assertFalse($inbound->isAuthoredByBotOrAgent);
        self::assertTrue($inbound->hasBotId);
        self::assertSame('A9', $inbound->authorAppId);
        self::assertSame(self::SECRET_TEXT, $inbound->text);

        // with the app's bot profile (its own bot user is not the person) and a mention: a mention of that person
        $mentionEvent = self::buildPersonThroughAppEvent('A9', '2.3');
        $mentionEvent['bot_profile'] = ['id' => 'B9', 'app_id' => 'A9', 'user_id' => 'UAPPBOT9', 'name' => 'integration'];
        $mentionEvent['text'] = '<@' . self::AGENT_USER_ID . '> please look';
        $mention = SlackAgentConnectionAdapter::parsePayload(self::buildEventCallback($mentionEvent))->first();
        self::assertSame(AgentConnectionInbound::KIND_MENTION, $mention?->kind);
        self::assertSame(self::PERSON_USER_ID, $mention->externalUserId);
        self::assertSame('please look', $mention->text);
    }

    public function testPostsWithoutAPersonStayDebugBotMessages(): void
    {
        $dispatchService = self::buildDispatch();
        $pureBotPosts = [
            'bot_message' => ['type' => 'message', 'subtype' => 'bot_message', 'channel' => self::CHANNEL_ID, 'channel_type' => 'channel',
                'bot_id' => 'B1', 'app_id' => 'A7', 'username' => 'deploys', 'text' => self::SECRET_TEXT, 'ts' => '8.1'],
            'a bot_id without a user' => ['type' => 'message', 'channel' => self::CHANNEL_ID, 'channel_type' => 'channel',
                'bot_id' => 'B2', 'app_id' => 'A7', 'text' => self::SECRET_TEXT, 'ts' => '8.2'],
            'a bot posting as its own bot user' => ['type' => 'message', 'channel' => self::CHANNEL_ID, 'channel_type' => 'channel',
                'bot_id' => 'B3', 'app_id' => 'A7', 'user' => 'UBOT7', 'bot_profile' => ['id' => 'B3', 'app_id' => 'A7', 'user_id' => 'UBOT7', 'name' => 'tracker'],
                'text' => '<@' . self::AGENT_USER_ID . '> hello', 'ts' => '8.3'],
        ];
        foreach ($pureBotPosts as $pureBotPost) {
            self::dispatchEvent($dispatchService, $pureBotPost);
            self::assertTrue(SlackAgentConnectionAdapter::isPureBotMessageOfEvent($pureBotPost));
        }

        $droppedInboundsService = $dispatchService->inMemoryAgentConnectionDroppedInboundsService;
        self::assertSame([], $droppedInboundsService->loggedWarnings);
        self::assertCount(3, $droppedInboundsService->storedDrops);
        foreach ($droppedInboundsService->storedDrops as $storedDrop) {
            self::assertSame(AgentConnectionDroppedInbound::LEVEL_DEBUG, $storedDrop['level']);
            self::assertSame(AgentConnectionInbound::IGNORED_BOT_MESSAGE, $storedDrop['ignoredReason']);
            self::assertFalse($storedDrop['isOwnApp']);
            self::assertFalse($storedDrop['isOwnBotUser']);
        }
        self::assertTrue($droppedInboundsService->storedDrops[0]['hasUser'], 'newest first: the bot user post names a user');
        self::assertFalse($droppedInboundsService->storedDrops[1]['hasUser']);
        self::assertFalse(SlackAgentConnectionAdapter::isPureBotMessageOfEvent(self::buildPersonThroughAppEvent('A9', '8.4')));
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
            self::assertTrue(SlackAgentConnectionAdapter::isOwnMessageOfEvent($ownPost, self::AGENT_USER_ID, 'A1'));
        }
        // the agent's bot by its bot profile (no app id, no user): own
        self::assertTrue(SlackAgentConnectionAdapter::isOwnMessageOfEvent(['bot_id' => 'BAGENT', 'bot_profile' => ['user_id' => self::AGENT_USER_ID]], self::AGENT_USER_ID, null));
        self::assertFalse(SlackAgentConnectionAdapter::isOwnMessageOfEvent(self::buildPersonThroughAppEvent('A9', '3.5'), self::AGENT_USER_ID, 'A1'));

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

    public function testEditsOfTheAgentsOwnPostsAreItsOwnByTheNestedMessage(): void
    {
        $nestedOwnMessages = [
            'by its user' => ['user' => self::AGENT_USER_ID, 'text' => 'x', 'ts' => '9.0'],
            'by its app' => ['bot_id' => 'BAGENT', 'app_id' => 'A1', 'user' => self::PERSON_USER_ID, 'text' => 'x', 'ts' => '9.0'],
            'by its bot profile' => ['bot_id' => 'BAGENT', 'bot_profile' => ['user_id' => self::AGENT_USER_ID], 'text' => 'x', 'ts' => '9.0'],
        ];
        foreach ($nestedOwnMessages as $label => $nestedOwnMessage) {
            foreach (['message_changed' => 'message', 'message_deleted' => 'previous_message'] as $subtype => $nestedKey) {
                $inbound = SlackAgentConnectionAdapter::parsePayload(self::buildEventCallback(['type' => 'message', 'subtype' => $subtype,
                    'channel' => self::CHANNEL_ID, 'channel_type' => 'channel', 'ts' => '9.1', $nestedKey => $nestedOwnMessage]))->first();
                self::assertSame(AgentConnectionInbound::KIND_IGNORED, $inbound?->kind, $label);
                self::assertTrue($inbound->isAuthoredByBotOrAgent, $label . ' ' . $subtype);
            }
        }

        $editOfAPersonsPostThroughAnApp = SlackAgentConnectionAdapter::parsePayload(self::buildEventCallback(['type' => 'message', 'subtype' => 'message_changed',
            'channel' => self::CHANNEL_ID, 'channel_type' => 'channel', 'ts' => '9.2', 'message' => self::buildPersonThroughAppEvent('A9', '9.0')]))->first();
        self::assertSame(AgentConnectionInbound::KIND_IGNORED, $editOfAPersonsPostThroughAnApp?->kind, 'an edit stays a SUBTYPE drop');
        self::assertFalse($editOfAPersonsPostThroughAnApp->isAuthoredByBotOrAgent, 'the person wrote it, not a bot');

        $dispatchService = self::buildDispatch();
        self::dispatchEvent($dispatchService, ['type' => 'message', 'subtype' => 'message_changed', 'channel' => self::CHANNEL_ID, 'ts' => '9.3',
            'message' => $nestedOwnMessages['by its app']]);
        $storedDrop = $dispatchService->inMemoryAgentConnectionDroppedInboundsService->storedDrops[0];
        self::assertSame(AgentConnectionDroppedInbound::LEVEL_DEBUG, $storedDrop['level']);
    }

    public function testARecordOf0401WithBotMessageWithPersonStillReadsAsAWarningGroupedByApp(): void
    {
        $droppedInboundsService = new InMemoryAgentConnectionDroppedInboundsService();
        $droppedInboundsService->storedDrops = [['droppedAt' => '2026-12-08 10:00:00', 'provider' => 'SLACK', 'reason' => 'IGNORED',
            'ignoredReason' => AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON, 'eventType' => 'message', 'appId' => 'A9', 'hasBotId' => true, 'hasUser' => true]];
        $oldDrop = $droppedInboundsService->findRecentDroppedInbounds(5, AgentConnectionDroppedInbound::LEVEL_WARNING)->first();
        self::assertSame(AgentConnectionDroppedInbound::LEVEL_WARNING, $oldDrop?->getLevel());
        self::assertSame(AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON, $oldDrop->ignoredReason);

        $unleveledOldDrop = AgentConnectionDroppedInbound::fromStoredArray(['provider' => 'SLACK', 'reason' => 'IGNORED', 'ignoredReason' => AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON]);
        $unleveledOldDrop->level = null;
        $unleveledOldDrop->externalAccountId = 'T1';
        $unleveledOldDrop->appId = 'A9';
        self::assertTrue($unleveledOldDrop->isReportedAsWarning());
        self::assertSame('SLACK|IGNORED|BOT_MESSAGE_WITH_PERSON|T1|app=A9', $unleveledOldDrop->buildIssuesGroupKey());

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
        self::dispatchEvent($dispatchService, ['type' => 'message', 'channel' => self::CHANNEL_ID, 'channel_type' => 'channel', 'bot_id' => 'B9', 'app_id' => 'A9',
            'user' => self::PERSON_USER_ID, 'bot_profile' => ['user_id' => self::PERSON_USER_ID], 'text' => self::SECRET_TEXT, 'ts' => '5.1']);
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
