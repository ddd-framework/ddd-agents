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
}
