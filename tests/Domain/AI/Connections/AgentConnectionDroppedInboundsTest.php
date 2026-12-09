<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\RecordingDroppedInboundDispatchService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Every event no worker gets is logged as one line with its reason, its event type and its workspace, never with the
 * message text or a user id: an IGNORED event (a bot's message, an edit, a message outside a thread, an unknown
 * payload type) and an event of a workspace without a system connection (a foreign team).
 */
class AgentConnectionDroppedInboundsTest extends UnitTestCase
{
    public function testAnIgnoredEventIsLoggedWithReasonAndTypeButNoContent(): void
    {
        $dispatchService = new RecordingDroppedInboundDispatchService();
        $dispatchService->dispatchInbounds(AgentConnection::PROVIDER_SLACK, SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev1', 'team_id' => 'T1', 'event' => [
            'type' => 'message', 'subtype' => 'message_changed', 'user' => 'U77', 'channel' => 'C1', 'text' => 'the secret plan', 'ts' => '1.1',
        ]]));

        self::assertSame(['Dropped SLACK event message:message_changed: IGNORED (SUBTYPE), workspace T1'], $dispatchService->loggedLines);
        self::assertSame(1, $dispatchService->getDroppedInboundsOfLastDispatch()->count());
    }

    public function testEachReasonOfTheAdapterIsNamed(): void
    {
        $dispatchService = new RecordingDroppedInboundDispatchService();
        $payloads = [
            ['type' => 'event_callback', 'team_id' => 'T1', 'event' => ['type' => 'message', 'subtype' => 'bot_message', 'bot_id' => 'B1', 'text' => 'hi', 'ts' => '1']],
            ['type' => 'event_callback', 'team_id' => 'T1', 'event' => ['type' => 'message', 'channel' => 'C1', 'user' => 'U1', 'text' => 'hello there', 'ts' => '2']],
            ['type' => 'event_callback', 'team_id' => 'T1', 'event' => ['type' => 'member_joined_channel', 'user' => 'U1']],
            ['type' => 'shortcut', 'team' => ['id' => 'T1']],
        ];
        foreach ($payloads as $payload) {
            $dispatchService->dispatchInbounds(AgentConnection::PROVIDER_SLACK, SlackAgentConnectionAdapter::parsePayload($payload));
        }

        self::assertSame([
            'Dropped SLACK event message: IGNORED (BOT_MESSAGE), workspace T1',
            'Dropped SLACK event message: IGNORED (EVENT_TYPE_NOT_HANDLED), workspace T1',
            'Dropped SLACK event member_joined_channel: IGNORED (NO_CHANNEL), workspace T1',
            'Dropped SLACK event shortcut: IGNORED (PAYLOAD_TYPE_NOT_HANDLED), no workspace',
        ], $dispatchService->loggedLines);
        foreach ($dispatchService->loggedLines as $loggedLine) {
            self::assertStringNotContainsString('hello', $loggedLine);
            self::assertStringNotContainsString('U1', $loggedLine);
        }
    }

    public function testAMentionOfAForeignWorkspaceIsLoggedAsWithoutSystemConnection(): void
    {
        $dispatchService = new RecordingDroppedInboundDispatchService();
        $dispatchService->systemConnection = AgentConnection::newInstance();
        $dispatchService->systemConnection->externalAccountId = 'T1';

        $dispatchService->dispatchInbounds(AgentConnection::PROVIDER_SLACK, SlackAgentConnectionAdapter::parsePayload(['type' => 'event_callback', 'event_id' => 'Ev2', 'team_id' => 'T9', 'event' => [
            'type' => 'app_mention', 'user' => 'U5', 'channel' => 'C1', 'text' => '<@UBOT> please help', 'ts' => '3.3',
        ]]));

        self::assertSame(['Dropped SLACK event app_mention: NO_SYSTEM_CONNECTION, workspace T9'], $dispatchService->loggedLines);
        self::assertSame(AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, $dispatchService->getDroppedInboundsOfLastDispatch()->first()?->reason);
    }

    public function testForeignNamesAreKeptToSafeCharactersAndCut(): void
    {
        $agentConnectionDroppedInbound = new AgentConnectionDroppedInbound();
        $agentConnectionDroppedInbound->provider = 'SLACK';
        $agentConnectionDroppedInbound->reason = AgentConnectionDroppedInbound::REASON_ENVELOPE_TYPE_NOT_HANDLED;
        $agentConnectionDroppedInbound->eventType = "slash commands\n<script>" . str_repeat('x', 100);

        $describedLine = $agentConnectionDroppedInbound->describe();
        self::assertStringNotContainsString("\n", $describedLine);
        self::assertStringNotContainsString('<', $describedLine);
        self::assertStringStartsWith('Dropped SLACK event slashcommandsscript', $describedLine);
    }
}
