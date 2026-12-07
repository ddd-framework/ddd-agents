<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionProviderCall;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Services\Connections\AgentConnectionLockCacheService;
use DDD\Infrastructure\Cache\Cache;
use DDD\Tests\Agents\Support\Connections\LockCache\CountingProviderReader;
use DDD\Tests\Agents\Support\Connections\LockCache\InMemoryLockAndCounterCacheDouble;
use DDD\Tests\Agents\Support\Connections\LockCache\LockCacheTestAgentConnectionLockCacheService;
use DDD\Tests\Agents\Support\Connections\LockCache\LockCacheTestAgentConnectionReadCacheService;
use DDD\Tests\Agents\Support\Connections\LockCache\LockCacheTestGoogleAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;
use RuntimeException;

/**
 * The locks and counters of the connections on a cache that refuses them (APCu loaded but switched off for the CLI,
 * `apc.enable_cli=0`, the default of a production image) and on one that holds them: the Google token refresh runs
 * without the lock instead of waiting 20 s and failing, a lock another process holds is still waited for, and the
 * read cache's generation counter really invalidates (it is bypassed when the cache cannot count).
 */
class AgentConnectionLockCacheTest extends UnitTestCase
{
    public function testTheTokenRefreshRunsWithoutTheLockWhenTheCacheRefusesEveryLock(): void
    {
        $lockCache = new InMemoryLockAndCounterCacheDouble();
        $lockCache->refusesEveryLockAndCounter = true;
        $googleAdapter = $this->buildGoogleAdapter($lockCache);

        $secretPayload = $googleAdapter->refreshTokenUnderLockForTest();

        self::assertSame('access-1', $secretPayload->get('accessToken'));
        self::assertSame(1, $googleAdapter->refreshes);
        self::assertSame(0, $googleAdapter->lockWaits, 'no wait for a lock nobody can hold');
        self::assertCount(2, $lockCache->acquiredLockKeys, 'the lock, then one probe');
        self::assertStringStartsWith(AgentConnectionLockCacheService::PROBE_KEY_PREFIX, $lockCache->acquiredLockKeys[1]);
    }

    public function testATokenRefreshLockHeldByAnotherProcessIsStillWaitedForAndFailsAfterItsTime(): void
    {
        $lockCache = new InMemoryLockAndCounterCacheDouble();
        $lockCache->heldLockKeys = ['agentConnectionTokenRefresh_7'];
        $googleAdapter = $this->buildGoogleAdapter($lockCache);

        try {
            $googleAdapter->refreshTokenUnderLockForTest();
            self::fail('a held lock that never comes free fails the call');
        } catch (AgentConnectionProviderException $providerException) {
            self::assertStringContainsString('Another call is refreshing the Google token', $providerException->getMessage());
        }
        self::assertSame(0, $googleAdapter->refreshes);
        self::assertSame(
            LockCacheTestGoogleAgentConnectionAdapter::REFRESH_LOCK_SECONDS * 1000 / LockCacheTestGoogleAgentConnectionAdapter::REFRESH_LOCK_POLL_MILLISECONDS,
            $googleAdapter->lockWaits
        );
    }

    public function testATokenRefreshLockThatComesFreeIsTakenAndReleased(): void
    {
        $lockCache = new InMemoryLockAndCounterCacheDouble();
        $lockCache->heldLockKeys = ['agentConnectionTokenRefresh_7'];
        $lockCache->releaseHeldLockAfterAcquireTries = 3;
        $googleAdapter = $this->buildGoogleAdapter($lockCache);

        $googleAdapter->refreshTokenUnderLockForTest();

        self::assertSame(1, $googleAdapter->refreshes);
        self::assertSame(3, $googleAdapter->lockWaits);
        self::assertSame(['agentConnectionTokenRefresh_7'], array_values(array_filter(
            $lockCache->releasedLockKeys,
            static fn (string $releasedLockKey): bool => !str_starts_with($releasedLockKey, AgentConnectionLockCacheService::PROBE_KEY_PREFIX)
        )));
        self::assertSame([], $lockCache->lockTokensByKey, 'no lock left behind');
    }

    public function testTheReadCacheInvalidatesThroughTheGenerationCounter(): void
    {
        $counterCache = new InMemoryLockAndCounterCacheDouble();
        $agentConnectionReadCacheService = new LockCacheTestAgentConnectionReadCacheService($counterCache);
        $providerReader = new CountingProviderReader();
        $agentConnection = $this->buildConnection();
        $providerCall = AgentConnectionProviderCall::of($providerReader, 'searchMails', 'offer')->cachedAs('mail:offer');

        self::assertSame('answer 1 for offer', $agentConnectionReadCacheService->remember($agentConnection, 'reach-a', $providerCall));
        self::assertSame('answer 1 for offer', $agentConnectionReadCacheService->remember($agentConnection, 'reach-a', $providerCall), 'served from the cache');
        $agentConnectionReadCacheService->invalidateConnection($agentConnection);
        self::assertSame(1, $counterCache->countersByKey['agentConnectionReadGeneration_7']);
        self::assertSame('answer 2 for offer', $agentConnectionReadCacheService->remember($agentConnection, 'reach-a', $providerCall), 'the invalidation reaches the next read');
        self::assertSame('answer 2 for offer', $agentConnectionReadCacheService->remember($agentConnection, 'reach-a', $providerCall));
        $agentConnectionReadCacheService->invalidateConnection(7);
        self::assertSame('answer 3 for offer', $agentConnectionReadCacheService->remember($agentConnection, 'reach-a', $providerCall), 'by id as well');
        self::assertSame(3, $providerReader->calls);
    }

    public function testTheReadCacheIsBypassedAndInvalidationNeverThrowsWhenTheCacheCannotCount(): void
    {
        $counterCache = new InMemoryLockAndCounterCacheDouble();
        $counterCache->refusesEveryLockAndCounter = true;
        $agentConnectionReadCacheService = new LockCacheTestAgentConnectionReadCacheService($counterCache);
        $providerReader = new CountingProviderReader();
        $agentConnection = $this->buildConnection();
        $providerCall = AgentConnectionProviderCall::of($providerReader, 'searchMails', 'offer')->cachedAs('mail:offer');

        $agentConnectionReadCacheService->invalidateConnection($agentConnection);
        self::assertSame('answer 1 for offer', $agentConnectionReadCacheService->remember($agentConnection, 'reach-a', $providerCall));
        self::assertSame('answer 2 for offer', $agentConnectionReadCacheService->remember($agentConnection, 'reach-a', $providerCall), 'every read goes to the provider');
        self::assertSame([], $counterCache->valuesByKey);
    }

    public function testTheProbesTellARefusingCacheFromOneThatHoldsLocksAndCounters(): void
    {
        $agentConnectionLockCacheService = new AgentConnectionLockCacheService();
        $holdingCache = new InMemoryLockAndCounterCacheDouble();
        self::assertTrue($agentConnectionLockCacheService->canCacheHoldLocks($holdingCache));
        self::assertTrue($agentConnectionLockCacheService->canCacheCount($holdingCache));
        self::assertSame([], $holdingCache->lockTokensByKey, 'the probe lock is released');
        self::assertSame([], $holdingCache->countersByKey, 'the probe counter is deleted');

        $refusingCache = new InMemoryLockAndCounterCacheDouble();
        $refusingCache->refusesEveryLockAndCounter = true;
        self::assertFalse($agentConnectionLockCacheService->canCacheHoldLocks($refusingCache));
        self::assertFalse($agentConnectionLockCacheService->canCacheCount($refusingCache));
    }

    public function testTheLockGroupIsTheConfiguredOneElseRedisWhenConfiguredElseTheDefault(): void
    {
        $agentConnectionLockCacheService = new LockCacheTestAgentConnectionLockCacheService();
        self::assertNull($agentConnectionLockCacheService->resolveLockAndCounterCacheGroup(), 'nothing configured: Core default group');

        $agentConnectionLockCacheService->configuredCacheGroups = [Cache::CACHE_GROUP_REDIS];
        self::assertSame(Cache::CACHE_GROUP_REDIS, $agentConnectionLockCacheService->resolveLockAndCounterCacheGroup());

        $agentConnectionLockCacheService->configuration = ['lockCacheGroup' => 'agentLocks'];
        self::assertSame('agentLocks', $agentConnectionLockCacheService->resolveLockAndCounterCacheGroup());
    }

    /** Core's real APCu cache in a CLI process with `apc.enable_cli=0`, as in a production worker */
    public function testCoresApcuCacheWithApcuSwitchedOffForTheCliRefusesLocksAndCountersAndTheProbesSayNo(): void
    {
        $probeAnswer = $this->runApcuProbe('0');
        self::assertFalse($probeAnswer['apcuEnabled']);
        self::assertNull($probeAnswer['lockToken'], 'no lock token');
        // Core before 3.61 answers null; from 3.61 a CacheCapabilityUnavailableException (a RuntimeException)
        self::assertNotFalse($probeAnswer['lockFailureIsRuntimeException'], 'a refused lock throws only a RuntimeException');
        self::assertTrue(is_a((string)$probeAnswer['incrementFailure'], RuntimeException::class, true), 'the increment is refused with a RuntimeException');
        self::assertFalse($probeAnswer['canCacheHoldLocks']);
        self::assertFalse($probeAnswer['canCacheCount']);
    }

    /** The same with `apc.enable_cli=1`, as in a development image */
    public function testCoresApcuCacheWithApcuSwitchedOnForTheCliHoldsLocksAndCounters(): void
    {
        $probeAnswer = $this->runApcuProbe('1');
        self::assertTrue($probeAnswer['apcuEnabled']);
        self::assertIsString($probeAnswer['lockToken']);
        self::assertNull($probeAnswer['incrementFailure']);
        self::assertTrue($probeAnswer['canCacheHoldLocks']);
        self::assertTrue($probeAnswer['canCacheCount']);
    }

    /** @return array<string, mixed> */
    protected function runApcuProbe(string $enableCli): array
    {
        if (!extension_loaded('apcu')) {
            self::markTestSkipped('APCu is not loaded in this PHP.');
        }
        $autoloadFile = dirname(__DIR__, 4) . '/vendor/autoload.php';
        if (!is_file($autoloadFile)) {
            self::markTestSkipped('The package has no vendor directory of its own (hosted run).');
        }
        $probeScript = dirname(__DIR__, 3) . '/Support/bin/probe-apcu-cache-locks.php';
        $command = escapeshellarg(PHP_BINARY) . ' -d apc.enable_cli=' . $enableCli . ' ' . escapeshellarg($probeScript) . ' ' . escapeshellarg($autoloadFile) . ' 2>&1';
        exec($command, $outputLines, $exitCode);
        self::assertSame(0, $exitCode, implode("\n", $outputLines));
        $probeAnswer = json_decode(implode("\n", $outputLines), true);
        self::assertIsArray($probeAnswer, implode("\n", $outputLines));
        return $probeAnswer;
    }

    protected function buildGoogleAdapter(InMemoryLockAndCounterCacheDouble $lockCache): LockCacheTestGoogleAgentConnectionAdapter
    {
        return (new LockCacheTestGoogleAgentConnectionAdapter($lockCache))->forConnection($this->buildConnection());
    }

    protected function buildConnection(): AgentConnection
    {
        $agentConnection = new AgentConnection();
        $agentConnection->id = 7;
        return $agentConnection;
    }
}
