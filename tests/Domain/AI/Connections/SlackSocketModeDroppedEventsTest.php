<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Services\Connections\Adapters\Slack\SocketMode\SlackSocketModeRunner;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundDispatchService;
use DDD\Tests\Agents\Support\Connections\RecordingDroppedInboundDispatchService;
use DDD\Tests\Agents\Support\Connections\ScriptedSlackAgentConnectionAdapter;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The Socket Mode command with `-v` prints one line per event no worker gets (an IGNORED event, a foreign workspace, an
 * envelope type the loop does not hand on); without `-v` it prints none, and the socket's own envelopes never.
 */
class SlackSocketModeDroppedEventsTest extends IntegrationTestCase
{
    public function testVerboseOutputNamesEveryDroppedEvent(): void
    {
        $this->replaceService(AgentConnectionInboundDispatchService::class, new RecordingDroppedInboundDispatchService());
        $bufferedOutput = new BufferedOutput(OutputInterface::VERBOSITY_VERBOSE);
        $slackSocketModeRunner = new SlackSocketModeRunner(new ScriptedSlackAgentConnectionAdapter(), $bufferedOutput);

        $slackSocketModeRunner->onMessage((string)json_encode(['type' => 'hello']));
        $slackSocketModeRunner->onMessage((string)json_encode(['type' => 'slash_commands', 'payload' => ['text' => 'secret']]));
        $slackSocketModeRunner->onMessage((string)json_encode(['type' => 'events_api', 'payload' => ['type' => 'event_callback', 'team_id' => 'T4', 'event' => [
            'type' => 'app_mention', 'user' => 'U1', 'channel' => 'C1', 'text' => 'help me', 'ts' => '1.1',
        ]]]));

        self::assertSame(
            "Dropped SLACK event slash_commands: ENVELOPE_TYPE_NOT_HANDLED, no workspace\nDropped SLACK event app_mention: NO_SYSTEM_CONNECTION, workspace T4\n",
            $bufferedOutput->fetch()
        );
    }

    public function testWithoutVerboseNothingIsPrinted(): void
    {
        $this->replaceService(AgentConnectionInboundDispatchService::class, new RecordingDroppedInboundDispatchService());
        $bufferedOutput = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL);
        $slackSocketModeRunner = new SlackSocketModeRunner(new ScriptedSlackAgentConnectionAdapter(), $bufferedOutput);

        $slackSocketModeRunner->onMessage((string)json_encode(['type' => 'slash_commands', 'payload' => []]));

        self::assertSame('', $bufferedOutput->fetch());
    }
}
