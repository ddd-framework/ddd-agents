<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Tests\Agents\Support\Connections\ChatSchemaVerdictCacheProbingService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The chat schema check across requests: a complete table is probed once and then read from the shared cache by
 * every later request (a new service instance); a missing table is never cached, so the request after the DDL sees
 * it; a failing cache never stops the probe.
 */
class AgentConnectionChatSchemaVerdictCacheTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ChatSchemaVerdictCacheProbingService::$sharedCompleteVerdicts = [];
    }

    public function testAfterTheFirstRequestACompleteSchemaIsReadFromTheSharedCacheWithoutAProbe(): void
    {
        $firstRequest = new ChatSchemaVerdictCacheProbingService();
        self::assertTrue($firstRequest->isChatSchemaComplete());
        self::assertCount(3, $firstRequest->probedTableNames, 'one probe per table');
        self::assertCount(3, ChatSchemaVerdictCacheProbingService::$sharedCompleteVerdicts);

        $laterRequest = new ChatSchemaVerdictCacheProbingService();
        self::assertTrue($laterRequest->isChatSchemaComplete());
        self::assertSame([], $laterRequest->probedTableNames, 'a later request probes nothing');
    }

    public function testAMissingTableIsNeverCachedSoTheNextRequestSeesTheDdl(): void
    {
        $beforeTheDdl = new ChatSchemaVerdictCacheProbingService();
        $beforeTheDdl->missingTableName = 'AgentConnectionThreadMessages';
        self::assertFalse($beforeTheDdl->isChatSchemaComplete());
        self::assertArrayNotHasKey(ChatSchemaVerdictCacheProbingService::COMPLETE_VERDICT_CACHE_KEY_PREFIX . 'AgentConnectionThreadMessages', ChatSchemaVerdictCacheProbingService::$sharedCompleteVerdicts);
        $beforeTheDdl->probedTableNames = [];
        self::assertFalse($beforeTheDdl->isChatSchemaComplete());
        self::assertSame([], $beforeTheDdl->probedTableNames, 'within the process a missing schema waits for its recheck');

        $afterTheDdl = new ChatSchemaVerdictCacheProbingService();
        self::assertTrue($afterTheDdl->isChatSchemaComplete());
        self::assertSame(['AgentConnectionThreadMessages'], $afterTheDdl->probedTableNames, 'only the table that was missing is probed again');
    }

    public function testAFailingCacheFallsBackToTheProbe(): void
    {
        $withoutCache = new ChatSchemaVerdictCacheProbingService();
        $withoutCache->isCacheFailing = true;
        self::assertTrue($withoutCache->isChatSchemaComplete());
        self::assertCount(3, $withoutCache->probedTableNames);

        $forgetting = new ChatSchemaVerdictCacheProbingService();
        $forgetting->isChatSchemaComplete();
        $forgetting->forgetProbedSchema();
        self::assertSame([], ChatSchemaVerdictCacheProbingService::$sharedCompleteVerdicts, 'forgetting also clears the shared verdicts');
    }
}
