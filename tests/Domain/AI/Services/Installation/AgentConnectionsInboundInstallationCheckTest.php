<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation;

use DDD\Domain\AI\MessageHandlers\Connections\AgentConnectionInboundMessage;
use DDD\Domain\AI\MessageHandlers\Connections\AgentConnectionsMessengerTransports;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * `connectionsInbound`: while an adapter that receives events is on, a missing inbound transport, a missing routing
 * line and a worker list without its consumer are each blocking; without such an adapter nothing is reported.
 */
class AgentConnectionsInboundInstallationCheckTest extends UnitTestCase
{
    public function testAMissingTransportAndRoutingAreBlocking(): void
    {
        $inboundCheck = new AgentConnectionsInboundInstallationCheckDouble();
        $findings = $inboundCheck->findInstallationFindings();
        self::assertSame(2, $findings->countBlockingFindings());
        self::assertSame([AgentConnectionsMessengerTransports::INBOUND, AgentConnectionInboundMessage::class], $findings->getSubjects());
    }

    public function testAWorkerListWithoutTheConsumerIsBlocking(): void
    {
        $inboundCheck = $this->buildInstalledCheck();
        $inboundCheck->consumedByWorkerList = false;
        $findings = $inboundCheck->findInstallationFindings();
        self::assertSame(1, $findings->countBlockingFindings());
        self::assertStringContainsString('no consumer', $findings->getElements()[0]->message);
    }

    public function testACompleteInstallationHasNoFinding(): void
    {
        $inboundCheck = $this->buildInstalledCheck();
        $inboundCheck->consumedByWorkerList = true;
        self::assertSame(0, $inboundCheck->findInstallationFindings()->count());

        $inboundCheck->consumedByWorkerList = null;
        self::assertSame(0, $inboundCheck->findInstallationFindings()->count(), 'without a worker list the workers are not judged');

        $inboundCheck->consumedByWorkerList = false;
        $inboundCheck->transportDsnsByName = [AgentConnectionsMessengerTransports::INBOUND => 'sync://'];
        self::assertSame(0, $inboundCheck->findInstallationFindings()->count(), 'a synchronous transport needs no consumer');
    }

    public function testARoutingByWildcardCounts(): void
    {
        $inboundCheck = $this->buildInstalledCheck();
        $inboundCheck->consumedByWorkerList = true;
        $inboundCheck->transportNamesByMessageClass = ['*' => AgentConnectionsMessengerTransports::INBOUND];
        self::assertSame(0, $inboundCheck->findInstallationFindings()->count());
    }

    public function testWithoutAnAdapterThatReceivesEventsNothingIsReported(): void
    {
        $inboundCheck = new AgentConnectionsInboundInstallationCheckDouble();
        $inboundCheck->inboundProviders = [];
        self::assertSame(0, $inboundCheck->findInstallationFindings()->count());
    }

    protected function buildInstalledCheck(): AgentConnectionsInboundInstallationCheckDouble
    {
        $inboundCheck = new AgentConnectionsInboundInstallationCheckDouble();
        $inboundCheck->transportDsnsByName = [AgentConnectionsMessengerTransports::INBOUND => 'amqp://broker/agent_connections_inbound'];
        $inboundCheck->transportNamesByMessageClass = AgentConnectionsMessengerTransports::ROUTING_BY_MESSAGE_CLASS;
        return $inboundCheck;
    }
}
