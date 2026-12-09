<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\Connections\EditsReportingDroppedInboundDispatchService;
use DDD\Tests\Agents\Support\Connections\RecordingDroppedInboundDispatchService;
use DDD\Tests\Agents\Support\Connections\SlackStepCardSignedDeliveryAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A drop that may have cost a person's message is reported (the issues log warning and the list of recent drops):
 * every reason the adapter gives a person's event (a subtype it does not read that can carry a new message, no user, a
 * payload it does not handle, a channel message it does not hand on), and every event of a workspace without a system
 * connection. Housekeeping subtypes (an edit, a link unfurl, a deletion, a join) stay a debug line. A bot's message
 * and the agent's own (also an edit of it) stay a debug line. The report names how the event arrived, the stage and
 * the lookup, never the text or the author.
 */
class AgentConnectionDroppedInboundWarningsTest extends UnitTestCase
{
    public const string AGENT_USER_ID = 'UAGENT';

    public const string SECRET_TEXT = 'the secret plan';

    /** @return array<string, mixed> an Events API body of one event of workspace T1, sent to app A1 */
    protected static function buildEventCallback(array $event, string $teamId = 'T1'): array
    {
        return [
            'type' => 'event_callback', 'event_id' => 'Ev' . md5(json_encode($event) ?: ''), 'team_id' => $teamId, 'api_app_id' => 'A1',
            'authorizations' => [['is_bot' => true, 'user_id' => self::AGENT_USER_ID, 'team_id' => $teamId]],
            'event' => $event,
        ];
    }

    protected static function dispatchPayload(RecordingDroppedInboundDispatchService $dispatchService, array $payload, string $inboundMode = AgentConnectionsConfiguration::SLACK_INBOUND_EVENTS_API): void
    {
        $dispatchService->dispatchInbounds(AgentConnection::PROVIDER_SLACK, SlackAgentConnectionAdapter::parsePayload($payload), $inboundMode);
    }

    protected static function buildDispatchWithSystemConnectionOfT1(): RecordingDroppedInboundDispatchService
    {
        $dispatchService = new RecordingDroppedInboundDispatchService();
        $dispatchService->systemConnection = AgentConnection::newInstance();
        $dispatchService->systemConnection->externalAccountId = 'T1';
        return $dispatchService;
    }

    public function testEveryReasonOfAPersonsEventIsReported(): void
    {
        $dispatchService = self::buildDispatchWithSystemConnectionOfT1();
        $payloads = [
            'a /me message' => self::buildEventCallback(['type' => 'message', 'subtype' => 'me_message', 'channel' => 'C1', 'channel_type' => 'channel', 'user' => 'U5', 'text' => self::SECRET_TEXT, 'ts' => '1.1']),
            'no user' => self::buildEventCallback(['type' => 'message', 'channel' => 'C1', 'channel_type' => 'channel', 'text' => self::SECRET_TEXT, 'ts' => '1.2']),
            'a payload not handled' => ['type' => 'view_submission', 'team' => ['id' => 'T1'], 'api_app_id' => 'A1'],
            'a channel message not handed on' => self::buildEventCallback(['type' => 'message', 'channel' => 'C1', 'channel_type' => 'mpim', 'user' => 'U5', 'text' => self::SECRET_TEXT, 'ts' => '1.3']),
            'a foreign workspace' => self::buildEventCallback(['type' => 'app_mention', 'channel' => 'C1', 'user' => 'U5', 'text' => '<@UAGENT> ' . self::SECRET_TEXT, 'ts' => '1.4'], 'T9'),
        ];
        foreach ($payloads as $payload) {
            self::dispatchPayload($dispatchService, $payload);
        }

        $reportedReasons = [];
        foreach ($dispatchService->reportedDrops as $reportedDrop) {
            $reportedReasons[] = $reportedDrop->reason . ($reportedDrop->ignoredReason !== null ? ':' . $reportedDrop->ignoredReason : '');
        }
        self::assertSame([
            'IGNORED:' . AgentConnectionInbound::IGNORED_SUBTYPE,
            'IGNORED:' . AgentConnectionInbound::IGNORED_NO_USER,
            'IGNORED:' . AgentConnectionInbound::IGNORED_PAYLOAD_TYPE_NOT_HANDLED,
            'IGNORED:' . AgentConnectionInbound::IGNORED_EVENT_TYPE_NOT_HANDLED,
            AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION,
        ], $reportedReasons);
        self::assertCount(5, $dispatchService->loggedLines, 'every drop keeps its debug line');
    }

    public function testBothEventsOfAMentionOfAWorkspaceWithoutConnectionAreReportedWithTheLookup(): void
    {
        $dispatchService = self::buildDispatchWithSystemConnectionOfT1();
        $event = ['channel' => 'C1', 'channel_type' => 'channel', 'user' => 'U5', 'text' => '<@UAGENT> ' . self::SECRET_TEXT, 'ts' => '2.1'];
        self::dispatchPayload($dispatchService, self::buildEventCallback(['type' => 'app_mention'] + $event, 'T9'));
        self::dispatchPayload($dispatchService, self::buildEventCallback(['type' => 'message'] + $event, 'T9'));

        self::assertCount(2, $dispatchService->reportedDrops);
        $mentionDrop = $dispatchService->reportedDrops[0];
        self::assertSame('app_mention', $mentionDrop->eventType);
        self::assertSame('message', $dispatchService->reportedDrops[1]->eventType);
        self::assertSame('T9', $mentionDrop->externalAccountId);
        self::assertSame('A1', $mentionDrop->providerAppId);
        self::assertSame(AgentConnectionsConfiguration::SLACK_INBOUND_EVENTS_API, $mentionDrop->inboundMode);
        self::assertSame(AgentConnectionsConfiguration::current()->getCurrentStage(), $mentionDrop->stage);
        self::assertSame([
            'provider=SLACK',
            'ownership=' . AgentConnection::OWNERSHIP_AGENT_OWNED,
            'environment=' . $mentionDrop->stage,
            'status!=' . AgentConnection::STATUS_REVOKED,
            'externalAccountId=T9',
        ], $mentionDrop->lookupKeys);
        self::assertSame(['T1'], $mentionDrop->candidateExternalAccountIds, 'the workspace the stage does have');
        self::assertInstanceOf(DateTime::class, $mentionDrop->droppedAt);
    }

    public function testBotAndOwnMessagesStayDebugLines(): void
    {
        $dispatchService = self::buildDispatchWithSystemConnectionOfT1();
        $payloads = [
            'a bot' => self::buildEventCallback(['type' => 'message', 'subtype' => 'bot_message', 'channel' => 'C1', 'channel_type' => 'channel', 'bot_id' => 'B1', 'text' => 'x', 'ts' => '3.1']),
            'a bot posting as its bot user' => self::buildEventCallback(['type' => 'message', 'subtype' => 'bot_message', 'channel' => 'C1', 'channel_type' => 'channel', 'bot_id' => 'B1', 'app_id' => 'A7', 'user' => 'U7', 'text' => 'x', 'ts' => '3.5']),
            'the agent through its app' => self::buildEventCallback(['type' => 'message', 'channel' => 'C1', 'channel_type' => 'channel', 'bot_id' => 'BAGENT', 'app_id' => 'A1', 'user' => self::AGENT_USER_ID, 'text' => 'x', 'ts' => '3.6']),
            'a person through the agent\'s own app' => self::buildEventCallback(['type' => 'message', 'channel' => 'C1', 'channel_type' => 'channel', 'bot_id' => 'BAGENT', 'app_id' => 'A1', 'user' => 'U5', 'text' => 'x', 'ts' => '3.7']),
            'the agent' => self::buildEventCallback(['type' => 'message', 'channel' => 'C1', 'channel_type' => 'channel', 'user' => self::AGENT_USER_ID, 'text' => 'x', 'ts' => '3.2']),
            'an edit of the agent\'s post' => self::buildEventCallback(['type' => 'message', 'subtype' => 'message_changed', 'channel' => 'C1', 'ts' => '3.3',
                'message' => ['user' => self::AGENT_USER_ID, 'text' => 'x', 'ts' => '3.0']]),
            'an unfurl of a bot post' => self::buildEventCallback(['type' => 'message', 'subtype' => 'message_changed', 'channel' => 'C1', 'ts' => '3.4',
                'message' => ['bot_id' => 'B1', 'text' => 'x', 'ts' => '3.0']]),
            'a reaction' => self::buildEventCallback(['type' => 'reaction_added', 'user' => 'U5', 'reaction' => 'eyes']),
        ];
        foreach ($payloads as $payload) {
            self::dispatchPayload($dispatchService, $payload, AgentConnectionsConfiguration::SLACK_INBOUND_SOCKET_MODE);
        }

        self::assertSame([], $dispatchService->reportedDrops);
        self::assertCount(8, $dispatchService->loggedLines);
        self::assertCount(8, $dispatchService->keptDebugDrops, 'every debug drop still reaches the list of recent drops');
    }

    public function testNoTextAndNoAuthorReachTheReport(): void
    {
        $dispatchService = self::buildDispatchWithSystemConnectionOfT1();
        self::dispatchPayload($dispatchService, self::buildEventCallback(['type' => 'message', 'subtype' => 'me_message', 'channel' => 'C1', 'channel_type' => 'channel', 'user' => 'U5', 'ts' => '4.1',
            'text' => self::SECRET_TEXT . ' and the old plan']));
        self::dispatchPayload($dispatchService, self::buildEventCallback(['type' => 'app_mention', 'channel' => 'C1', 'user' => 'U5', 'text' => self::SECRET_TEXT, 'ts' => '4.2',
            'user_profile' => ['real_name' => 'Pat Example']], 'T9'));

        self::assertCount(2, $dispatchService->reportedDrops);
        foreach ($dispatchService->reportedDrops as $reportedDrop) {
            $reportText = json_encode($reportedDrop->toStoredArray()) . "\n" . $reportedDrop->describe();
            foreach (['secret plan', 'old plan', 'U5', 'Pat Example', 'C1'] as $content) {
                self::assertStringNotContainsString($content, $reportText);
            }
        }
    }

    public function testASignedBodyThatIsNoJsonObjectIsADropInsteadOfNothing(): void
    {
        putenv(SlackStepCardSignedDeliveryAdapter::SIGNING_SECRET_ENVIRONMENT_VARIABLE . '=drop-signing-secret');
        try {
            $rawBody = 'not json';
            $receivedAt = new DateTime();
            $timestamp = (string)$receivedAt->getTimestamp();
            $inbounds = (new SlackStepCardSignedDeliveryAdapter())->verifyAndParseDelivery([
                'content-type' => 'application/json',
                'x-slack-request-timestamp' => $timestamp,
                'x-slack-signature' => 'v0=' . hash_hmac('sha256', 'v0:' . $timestamp . ':' . $rawBody, 'drop-signing-secret'),
            ], $rawBody, $receivedAt);
        } finally {
            putenv(SlackStepCardSignedDeliveryAdapter::SIGNING_SECRET_ENVIRONMENT_VARIABLE);
        }

        self::assertSame(1, $inbounds->count());
        $dispatchService = self::buildDispatchWithSystemConnectionOfT1();
        $dispatchService->dispatchInbounds(AgentConnection::PROVIDER_SLACK, $inbounds, AgentConnectionsConfiguration::SLACK_INBOUND_EVENTS_API);
        self::assertSame(['Dropped SLACK event unparseable: IGNORED (PAYLOAD_TYPE_NOT_HANDLED), no workspace'], $dispatchService->loggedLines);
        self::assertCount(1, $dispatchService->reportedDrops);
    }

    public function testHousekeepingSubtypesOfAPersonStayDebugLines(): void
    {
        $dispatchService = self::buildDispatchWithSystemConnectionOfT1();
        $timestamp = 10;
        foreach (AgentConnectionDroppedInbound::UNREPORTED_MESSAGE_SUBTYPES as $subtype) {
            $event = ['type' => 'message', 'subtype' => $subtype, 'channel' => 'C1', 'channel_type' => 'channel', 'user' => 'U5', 'text' => 'x', 'ts' => ($timestamp++) . '.1'];
            if ($subtype === 'message_changed') {
                // a person's edit, and the link unfurl Slack sends as one
                unset($event['user']);
                $event['message'] = ['user' => 'U5', 'text' => 'see https://example.com', 'ts' => '9.0', 'attachments' => [['from_url' => 'https://example.com']]];
            }
            self::dispatchPayload($dispatchService, self::buildEventCallback($event));
        }

        self::assertSame([], $dispatchService->reportedDrops);
        self::assertCount(count(AgentConnectionDroppedInbound::UNREPORTED_MESSAGE_SUBTYPES), $dispatchService->loggedLines, 'every drop keeps its debug line');
        foreach (['message_changed', 'message_deleted', 'channel_join', 'channel_leave', 'group_join', 'group_leave', 'channel_topic', 'channel_purpose',
            'channel_name', 'channel_archive', 'channel_unarchive', 'pinned_item', 'unpinned_item', 'ekm_access_denied', 'reminder_add'] as $requiredSubtype) {
            self::assertContains($requiredSubtype, AgentConnectionDroppedInbound::UNREPORTED_MESSAGE_SUBTYPES);
        }
    }

    public function testASubtypeThatMayCarryAPersonsMessageStillWarns(): void
    {
        $dispatchService = self::buildDispatchWithSystemConnectionOfT1();
        $subtypes = ['me_message', 'file_comment', 'huddle_thread', 'a_subtype_slack_adds_later'];
        foreach ($subtypes as $index => $subtype) {
            self::dispatchPayload($dispatchService, self::buildEventCallback(['type' => 'message', 'subtype' => $subtype, 'channel' => 'C1', 'channel_type' => 'channel',
                'user' => 'U5', 'text' => 'x', 'ts' => (20 + $index) . '.1']));
        }

        $reportedSubtypes = [];
        foreach ($dispatchService->reportedDrops as $reportedDrop) {
            self::assertSame(AgentConnectionInbound::IGNORED_SUBTYPE, $reportedDrop->ignoredReason);
            $reportedSubtypes[] = $reportedDrop->getEventSubtype();
        }
        self::assertSame($subtypes, $reportedSubtypes);
    }

    public function testASubtypeTheAdapterDoesNotReadWarnsAndOneItReadsIsNoDrop(): void
    {
        foreach (SlackAgentConnectionAdapter::READ_MESSAGE_SUBTYPES as $readSubtype) {
            self::assertNotContains($readSubtype, AgentConnectionDroppedInbound::UNREPORTED_MESSAGE_SUBTYPES, 'a subtype the adapter reads is never silenced');
        }
        $dispatchService = self::buildDispatchWithSystemConnectionOfT1();
        self::dispatchPayload($dispatchService, self::buildEventCallback(['type' => 'message', 'subtype' => 'thread_broadcast', 'channel' => 'C1', 'channel_type' => 'channel',
            'user' => 'U5', 'text' => 'x', 'ts' => '30.2', 'thread_ts' => '30.1']));
        self::assertSame([], $dispatchService->loggedLines, 'thread_broadcast is read: no drop at all');

        $narrowedDrop = new AgentConnectionDroppedInbound();
        $narrowedDrop->reason = AgentConnectionDroppedInbound::REASON_IGNORED;
        $narrowedDrop->ignoredReason = AgentConnectionInbound::IGNORED_SUBTYPE;
        $narrowedDrop->eventType = 'message:file_share';
        self::assertTrue($narrowedDrop->isReportedAsWarning(), 'file_share, were it not read, warns');
        $narrowedDrop->eventType = 'message:message_changed';
        self::assertFalse($narrowedDrop->isReportedAsWarning());
    }

    public function testAHostReportsAnotherSetThroughTheDispatchHook(): void
    {
        $dispatchService = new EditsReportingDroppedInboundDispatchService();
        self::dispatchPayload($dispatchService, self::buildEventCallback(['type' => 'message', 'subtype' => 'message_changed', 'channel' => 'C1', 'ts' => '40.1',
            'message' => ['user' => 'U5', 'text' => 'x', 'ts' => '40.0']]));
        self::dispatchPayload($dispatchService, self::buildEventCallback(['type' => 'message', 'subtype' => 'channel_join', 'channel' => 'C1', 'user' => 'U5', 'ts' => '40.2']));

        self::assertCount(1, $dispatchService->reportedDrops);
        self::assertSame('message_changed', $dispatchService->reportedDrops[0]->getEventSubtype());
    }
}
