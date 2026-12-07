<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Contract;

use DDD\Domain\AI\MessageHandlers\AgentMessengerTransports;
use DDD\Domain\AI\MessageHandlers\Connections\AgentConnectionsMessengerTransports;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The host templates carry the inbound transport of AgentConnections as a commented block: uncommented, the messenger
 * template holds exactly `AgentConnectionsMessengerTransports` (transport and routing) beside the agent's, and the
 * example worker list a consumer of it.
 */
class ConnectionsInboundTransportInTheHostTemplatesTest extends TestCase
{
    public const string MESSENGER_TEMPLATE = VoiceTransportsInTheHostTemplatesTest::MESSENGER_TEMPLATE;

    public const string EXAMPLE_WORKER_LIST = VoiceTransportsInTheHostTemplatesTest::EXAMPLE_WORKER_LIST;

    /** @var string A commented line of the inbound block: the transport, its routing line, its consumer */
    public const string INBOUND_LINE_PATTERN = '/^( *)# ((?:agent_connections_inbound: \{.*\}|\'[^\']+\': agent_connections_inbound|- \{transport: agent_connections_inbound,.*\})$)/m';

    public function testTheMessengerTemplateWithItsInboundLinesUncommentedHoldsTheInboundTransportAndRouting(): void
    {
        $uncommentedCount = 0;
        $uncommentedTemplate = (string)preg_replace(static::INBOUND_LINE_PATTERN, '$1$2', (string)file_get_contents(static::MESSENGER_TEMPLATE), -1, $uncommentedCount);
        $messengerConfiguration = Yaml::parse($uncommentedTemplate)['framework']['messenger'];

        static::assertSame(2, $uncommentedCount);
        $transportNames = array_keys($messengerConfiguration['transports']);
        sort($transportNames);
        $expectedTransportNames = [...AgentMessengerTransports::ALL, ...AgentConnectionsMessengerTransports::ALL];
        sort($expectedTransportNames);
        static::assertSame($expectedTransportNames, $transportNames);
        static::assertSame(['max_retries' => 0], $messengerConfiguration['transports'][AgentConnectionsMessengerTransports::INBOUND]['retry_strategy']);
        foreach (AgentConnectionsMessengerTransports::ROUTING_BY_MESSAGE_CLASS as $messageClass => $transport) {
            static::assertSame($transport, $messengerConfiguration['routing'][$messageClass]);
        }
    }

    public function testTheWorkerListWithItsInboundLineUncommentedHasTheInboundConsumer(): void
    {
        $uncommentedCount = 0;
        $uncommentedWorkerList = (string)preg_replace(static::INBOUND_LINE_PATTERN, '$1$2', (string)file_get_contents(static::EXAMPLE_WORKER_LIST), -1, $uncommentedCount);
        $consumers = Yaml::parse($uncommentedWorkerList)['consumers'];

        static::assertSame(1, $uncommentedCount);
        static::assertContains(AgentConnectionsMessengerTransports::INBOUND, array_column($consumers, 'transport'));
    }
}
