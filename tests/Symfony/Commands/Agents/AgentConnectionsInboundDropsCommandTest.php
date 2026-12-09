<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Symfony\Commands\Agents\AgentConnectionsInboundDropsCommand;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDroppedInboundsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use DDD\Infrastructure\Base\DateTime\DateTime;
use ReflectionClass;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `app:agent:connections:inbound-drops` reads the list of recent drops, newest first, and prints it as a table or as
 * JSON (`--format=json`): reason, event type and subtype, workspace, app, mode, stage and the lookup keys; it names the
 * cache it reads and says so when that cache does not reach the web processes. A bad option is INVALID.
 */
class AgentConnectionsInboundDropsCommandTest extends UnitTestCase
{
    protected static function buildServiceWithTwoDrops(): InMemoryAgentConnectionDroppedInboundsService
    {
        $agentConnectionDroppedInboundsService = new InMemoryAgentConnectionDroppedInboundsService();
        $olderDrop = new AgentConnectionDroppedInbound();
        $olderDrop->provider = 'SLACK';
        $olderDrop->reason = AgentConnectionDroppedInbound::REASON_IGNORED;
        $olderDrop->ignoredReason = AgentConnectionInbound::IGNORED_SUBTYPE;
        $olderDrop->eventType = 'message:message_changed';
        $olderDrop->externalAccountId = 'T1';
        $olderDrop->inboundMode = 'SOCKET_MODE';
        $olderDrop->configuredInboundMode = 'SOCKET_MODE';
        $olderDrop->stage = 'dev';
        $olderDrop->droppedAt = DateTime::fromString('2026-12-01 10:00:00');
        $agentConnectionDroppedInboundsService->rememberDroppedInbound($olderDrop);
        $newerDrop = new AgentConnectionDroppedInbound();
        $newerDrop->provider = 'SLACK';
        $newerDrop->reason = AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION;
        $newerDrop->eventType = 'app_mention';
        $newerDrop->externalAccountId = 'T9';
        $newerDrop->providerAppId = 'A1';
        $newerDrop->inboundMode = 'EVENTS_API';
        $newerDrop->configuredInboundMode = 'EVENTS_API';
        $newerDrop->stage = 'local';
        $newerDrop->configStage = 'prod';
        $newerDrop->lookupKeys = ['provider=SLACK', 'environment=local', 'externalAccountId=T9'];
        $newerDrop->droppedAt = DateTime::fromString('2026-12-01 10:05:00');
        $agentConnectionDroppedInboundsService->rememberDroppedInbound($newerDrop);
        return $agentConnectionDroppedInboundsService;
    }

    public function testTheCommandKeepsItsNameAndOptions(): void
    {
        $asCommandAttributes = (new ReflectionClass(AgentConnectionsInboundDropsCommand::class))->getAttributes(AsCommand::class);
        self::assertSame('app:agent:connections:inbound-drops', $asCommandAttributes[0]->newInstance()->name);
        $commandDefinition = (new AgentConnectionsInboundDropsCommand())->getDefinition();
        self::assertSame(['limit', 'format'], array_keys($commandDefinition->getOptions()));
        self::assertSame('20', $commandDefinition->getOption('limit')->getDefault());
        self::assertSame('text', $commandDefinition->getOption('format')->getDefault());
    }

    public function testTheTableShowsTheNewestDropFirstWithItsLookup(): void
    {
        $commandTester = new CommandTester(new AgentConnectionsInboundDropsProbeCommand(self::buildServiceWithTwoDrops()));

        self::assertSame(Command::SUCCESS, $commandTester->execute([]));
        $display = $commandTester->getDisplay();
        self::assertStringStartsWith('Cache: redis (Redis)', $display);
        self::assertStringNotContainsString('kept per process family', $display);
        $newerRowPosition = strpos($display, '2026-12-01 10:05:00');
        $olderRowPosition = strpos($display, '2026-12-01 10:00:00');
        self::assertNotFalse($newerRowPosition);
        self::assertNotFalse($olderRowPosition);
        self::assertLessThan($olderRowPosition, $newerRowPosition, 'newest first');
        self::assertStringContainsString('NO_SYSTEM_CONNECTION', $display);
        self::assertStringContainsString('IGNORED (SUBTYPE)', $display);
        self::assertStringContainsString('message_changed', $display);
        self::assertStringContainsString('EVENTS_API (EVENTS_API)', $display);
        self::assertStringContainsString('local (prod)', $display);
        self::assertStringContainsString('environment=local', $display);
    }

    public function testTheLimitKeepsTheNewest(): void
    {
        $commandTester = new CommandTester(new AgentConnectionsInboundDropsProbeCommand(self::buildServiceWithTwoDrops()));

        self::assertSame(Command::SUCCESS, $commandTester->execute(['--limit' => '1']));
        self::assertStringContainsString('2026-12-01 10:05:00', $commandTester->getDisplay());
        self::assertStringNotContainsString('2026-12-01 10:00:00', $commandTester->getDisplay());
    }

    public function testJsonCarriesTheCacheAndEveryDropAsADocument(): void
    {
        $commandTester = new CommandTester(new AgentConnectionsInboundDropsProbeCommand(self::buildServiceWithTwoDrops()));

        self::assertSame(Command::SUCCESS, $commandTester->execute(['--format' => 'json']));
        $jsonDocument = json_decode($commandTester->getDisplay(), true);
        self::assertIsArray($jsonDocument);
        self::assertSame('redis', $jsonDocument['cacheGroup']);
        self::assertTrue($jsonDocument['sharedWithWebProcesses']);
        self::assertSame(2, $jsonDocument['count']);
        self::assertSame('NO_SYSTEM_CONNECTION', $jsonDocument['drops'][0]['reason']);
        self::assertSame('app_mention', $jsonDocument['drops'][0]['eventType']);
        self::assertNull($jsonDocument['drops'][0]['eventSubtype']);
        self::assertSame('A1', $jsonDocument['drops'][0]['providerAppId']);
        self::assertSame(['provider=SLACK', 'environment=local', 'externalAccountId=T9'], $jsonDocument['drops'][0]['lookupKeys']);
        self::assertSame('message', $jsonDocument['drops'][1]['eventType']);
        self::assertSame('message_changed', $jsonDocument['drops'][1]['eventSubtype']);
        self::assertSame('SUBTYPE', $jsonDocument['drops'][1]['ignoredReason']);
    }

    public function testAnEmptyListAndAProcessLocalCacheAreSaid(): void
    {
        $agentConnectionDroppedInboundsService = new InMemoryAgentConnectionDroppedInboundsService();
        $agentConnectionDroppedInboundsService->cacheGroup = null;
        $agentConnectionDroppedInboundsService->sharedWithWebProcesses = false;
        $commandTester = new CommandTester(new AgentConnectionsInboundDropsProbeCommand($agentConnectionDroppedInboundsService));

        self::assertSame(Command::SUCCESS, $commandTester->execute([]));
        self::assertStringContainsString('Cache: default group (Apc)', $commandTester->getDisplay());
        self::assertStringContainsString('kept per process family', $commandTester->getDisplay());
        self::assertStringContainsString('No dropped inbound events kept.', $commandTester->getDisplay());

        self::assertSame(Command::SUCCESS, $commandTester->execute(['--format' => 'json']));
        self::assertSame(['cacheGroup' => null, 'cacheBackend' => 'Apc', 'sharedWithWebProcesses' => false, 'count' => 0, 'drops' => []], json_decode($commandTester->getDisplay(), true));
    }

    public function testABadOptionIsInvalid(): void
    {
        $commandTester = new CommandTester(new AgentConnectionsInboundDropsProbeCommand(new InMemoryAgentConnectionDroppedInboundsService()));

        self::assertSame(Command::INVALID, $commandTester->execute(['--format' => 'xml']));
        self::assertSame(Command::INVALID, $commandTester->execute(['--limit' => '0']));
        self::assertSame(Command::INVALID, $commandTester->execute(['--limit' => 'many']));
    }
}
