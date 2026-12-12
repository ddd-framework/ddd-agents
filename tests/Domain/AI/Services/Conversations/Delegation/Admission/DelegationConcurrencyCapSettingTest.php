<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Delegation\Admission;

use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The sub-agents of one tree that run at once are a host setting (`AI.concurrency.maxConcurrentSubAgents`, default 5,
 * at least 1); the package's config file names the default.
 */
class DelegationConcurrencyCapSettingTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testThePackageDefaultIsFiveAndTheHostChangesIt(): void
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = self::instantiateWithoutConstructor(AIConversationRunClaimsService::class);
        self::assertSame(AIConversationRunClaimsService::DELEGATION_CONCURRENCY_CAP, $aIConversationRunClaimsService->getDelegationConcurrencyCap());
        self::assertSame(5, (require dirname(__DIR__, 7) . '/config/app/AI/concurrency.php')['maxConcurrentSubAgents']);

        Config::overrideSettingForTest(AIConversationRunClaimsService::DELEGATION_CONCURRENCY_CAP_SETTING, 8);
        self::assertSame(8, $aIConversationRunClaimsService->getDelegationConcurrencyCap());

        Config::overrideSettingForTest(AIConversationRunClaimsService::DELEGATION_CONCURRENCY_CAP_SETTING, 0);
        self::assertSame(1, $aIConversationRunClaimsService->getDelegationConcurrencyCap());
    }

    public function testTheToolRunsHaveACapOfTheirOwnDefaultTwelve(): void
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = self::instantiateWithoutConstructor(AIConversationRunClaimsService::class);
        self::assertSame(AIConversationRunClaimsService::TOOL_RUN_CONCURRENCY_CAP, $aIConversationRunClaimsService->getToolRunConcurrencyCap());
        self::assertSame(12, (require dirname(__DIR__, 7) . '/config/app/AI/concurrency.php')['maxConcurrentToolRuns']);

        Config::overrideSettingForTest(AIConversationRunClaimsService::DELEGATION_CONCURRENCY_CAP_SETTING, 2);
        self::assertSame(12, $aIConversationRunClaimsService->getToolRunConcurrencyCap(), 'the model sub-agents\' cap does not limit the tool runs');

        Config::overrideSettingForTest(AIConversationRunClaimsService::TOOL_RUN_CONCURRENCY_CAP_SETTING, 20);
        self::assertSame(20, $aIConversationRunClaimsService->getToolRunConcurrencyCap());

        Config::overrideSettingForTest(AIConversationRunClaimsService::TOOL_RUN_CONCURRENCY_CAP_SETTING, -3);
        self::assertSame(1, $aIConversationRunClaimsService->getToolRunConcurrencyCap());
    }
}
