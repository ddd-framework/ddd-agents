<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\AgentConnectionDroppedInboundsService;
use DDD\Infrastructure\Logging\IssuesFingerprintBuilder;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDroppedInboundsService;
use DDD\Tests\Agents\Support\Connections\UnavailableCacheAgentConnectionDroppedInboundsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A reported drop is kept in the list of recent drops (newest first, cut at its size) and written as one WARNING of
 * the issues log per reason and workspace within the warning interval: its error group is the reason, the adapter's
 * reason and the workspace, its section the way the event arrived, and its context the drop's names and keys.
 */
class AgentConnectionDroppedInboundsServiceTest extends UnitTestCase
{
    protected static function buildDrop(string $reason, ?string $ignoredReason, string $teamId, string $inboundMode = AgentConnectionsConfiguration::SLACK_INBOUND_EVENTS_API): AgentConnectionDroppedInbound
    {
        $agentConnectionDroppedInbound = new AgentConnectionDroppedInbound();
        $agentConnectionDroppedInbound->provider = 'SLACK';
        $agentConnectionDroppedInbound->reason = $reason;
        $agentConnectionDroppedInbound->ignoredReason = $ignoredReason;
        $agentConnectionDroppedInbound->eventType = 'message';
        $agentConnectionDroppedInbound->externalAccountId = $teamId;
        $agentConnectionDroppedInbound->inboundMode = $inboundMode;
        return $agentConnectionDroppedInbound;
    }

    public function testOneWarningPerReasonAndWorkspaceButEveryDropIsKept(): void
    {
        $agentConnectionDroppedInboundsService = new InMemoryAgentConnectionDroppedInboundsService();
        $drops = [
            self::buildDrop(AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, null, 'T9'),
            self::buildDrop(AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, null, 'T9'),
            self::buildDrop(AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, null, 'T8'),
            self::buildDrop(AgentConnectionDroppedInbound::REASON_IGNORED, AgentConnectionInbound::IGNORED_SUBTYPE, 'T9', AgentConnectionsConfiguration::SLACK_INBOUND_SOCKET_MODE),
        ];
        foreach ($drops as $drop) {
            $agentConnectionDroppedInboundsService->reportDroppedInbound($drop);
        }

        self::assertCount(3, $agentConnectionDroppedInboundsService->loggedWarnings, 'the second drop of NO_SYSTEM_CONNECTION in T9 is no second line');
        self::assertCount(4, $agentConnectionDroppedInboundsService->storedDrops);
        self::assertSame('T9', $agentConnectionDroppedInboundsService->storedDrops[0]['externalAccountId']);
        self::assertSame('SUBTYPE', $agentConnectionDroppedInboundsService->storedDrops[0]['ignoredReason'], 'newest first');
        self::assertSame([IssuesLogService::LOG_MESSAGE_SECTION_HTTP, IssuesLogService::LOG_MESSAGE_SECTION_HTTP, IssuesLogService::LOG_MESSAGE_SECTION_CLI], $agentConnectionDroppedInboundsService->loggedWarningSections);
        self::assertSame('Dropped SLACK event message: NO_SYSTEM_CONNECTION, workspace T9', $agentConnectionDroppedInboundsService->loggedWarnings[0]->getMessage());
        self::assertSame('T9', $agentConnectionDroppedInboundsService->loggedWarningContexts[0]['agentConnectionInboundDrop']['externalAccountId']);
    }

    public function testTheErrorGroupIsTheReasonAndTheWorkspace(): void
    {
        $agentConnectionDroppedInboundsService = new InMemoryAgentConnectionDroppedInboundsService();
        $agentConnectionDroppedInboundsService->reportDroppedInbound(self::buildDrop(AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, null, 'T9'));
        $agentConnectionDroppedInboundsService->reportDroppedInbound(self::buildDrop(AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, null, 'T8'));
        $agentConnectionDroppedInboundsService->reportDroppedInbound(self::buildDrop(AgentConnectionDroppedInbound::REASON_IGNORED, AgentConnectionInbound::IGNORED_NO_USER, 'T9'));

        $issuesFingerprintBuilder = new IssuesFingerprintBuilder();
        $discriminators = [];
        foreach ($agentConnectionDroppedInboundsService->loggedWarnings as $loggedWarning) {
            $discriminators[] = $issuesFingerprintBuilder->getDiscriminator($loggedWarning);
        }
        self::assertSame([
            'own:agentConnectionInboundDropped:SLACK|NO_SYSTEM_CONNECTION||T9',
            'own:agentConnectionInboundDropped:SLACK|NO_SYSTEM_CONNECTION||T8',
            'own:agentConnectionInboundDropped:SLACK|IGNORED|NO_USER|T9',
        ], $discriminators);
    }

    public function testTheListIsCutAtItsSizeAndReadNewestFirst(): void
    {
        $agentConnectionDroppedInboundsService = new InMemoryAgentConnectionDroppedInboundsService();
        for ($dropNumber = 1; $dropNumber <= AgentConnectionDroppedInboundsService::MAXIMUM_KEPT_DROPS + 5; $dropNumber++) {
            $agentConnectionDroppedInboundsService->rememberDroppedInbound(self::buildDrop(AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, null, 'T' . $dropNumber));
        }

        self::assertCount(AgentConnectionDroppedInboundsService::MAXIMUM_KEPT_DROPS, $agentConnectionDroppedInboundsService->storedDrops);
        $recentDrops = $agentConnectionDroppedInboundsService->findRecentDroppedInbounds(3);
        self::assertSame(3, $recentDrops->count());
        self::assertSame('T' . (AgentConnectionDroppedInboundsService::MAXIMUM_KEPT_DROPS + 5), $recentDrops->first()?->externalAccountId);
    }

    public function testAStoredDropReadsBackWithEveryField(): void
    {
        $agentConnectionDroppedInbound = self::buildDrop(AgentConnectionDroppedInbound::REASON_IGNORED, AgentConnectionInbound::IGNORED_SUBTYPE, 'T1');
        $agentConnectionDroppedInbound->eventType = 'message:message_deleted';
        $agentConnectionDroppedInbound->providerAppId = 'A1';
        $agentConnectionDroppedInbound->stage = 'prod';
        $agentConnectionDroppedInbound->configStage = 'prod';
        $agentConnectionDroppedInbound->configuredInboundMode = 'EVENTS_API';
        $agentConnectionDroppedInbound->lookupKeys = ['environment=prod'];
        $agentConnectionDroppedInbound->candidateExternalAccountIds = ['T1'];
        $agentConnectionDroppedInbound->level = AgentConnectionDroppedInbound::LEVEL_DEBUG;
        $agentConnectionDroppedInbound->hasBotId = true;
        $agentConnectionDroppedInbound->appId = 'A9';
        $agentConnectionDroppedInbound->hasUser = true;
        $agentConnectionDroppedInbound->isOwnApp = true;
        $agentConnectionDroppedInbound->isOwnBotUser = true;
        $agentConnectionDroppedInbound->subtype = 'message_deleted';

        $storedDrop = $agentConnectionDroppedInbound->toStoredArray();
        self::assertSame($storedDrop, AgentConnectionDroppedInbound::fromStoredArray($storedDrop)->toStoredArray());
        self::assertSame('message', $storedDrop['eventType']);
        self::assertSame('message_deleted', $storedDrop['eventSubtype']);
    }

    public function testWithoutAUsableCacheEveryDropIsWarnedAndNothingThrows(): void
    {
        $agentConnectionDroppedInboundsService = new UnavailableCacheAgentConnectionDroppedInboundsService();
        $agentConnectionDroppedInboundsService->reportDroppedInbound(self::buildDrop(AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, null, 'T9'));
        $agentConnectionDroppedInboundsService->reportDroppedInbound(self::buildDrop(AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, null, 'T9'));

        self::assertCount(2, $agentConnectionDroppedInboundsService->loggedWarnings, 'no throttle without a cache: less dedup, never a lost warning');
        self::assertSame(0, $agentConnectionDroppedInboundsService->findRecentDroppedInbounds(20)->count());
        self::assertFalse($agentConnectionDroppedInboundsService->isCacheSharedWithWebProcesses());
        self::assertStringStartsWith('unavailable (', $agentConnectionDroppedInboundsService->describeCacheBackend());
    }
}
