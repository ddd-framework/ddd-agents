<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Services\Conversations\AgentActivityLinesService;
use DDD\Tests\Agents\Support\Connections\LockCache\InMemoryLockAndCounterCacheDouble;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The narrator lock of the activity lines tells a cache that refuses every lock (APCu loaded but switched off for the
 * CLI) from a lock another narration holds: only a held lock skips the narration; a refusing cache narrates without it.
 * A cache that cannot take locks at all (Core 3.61.0: `canHoldLocks()` false, `acquireLock()` throws) narrates without
 * the lock too, instead of landing in the catch that skips the narration.
 */
class AgentActivityLinesNarratorLockProbeTest extends UnitTestCase
{
    public function testTheProbeSaysNoForACacheThatRefusesEveryLockAndYesForOneThatHoldsLocks(): void
    {
        $refusingCache = new InMemoryLockAndCounterCacheDouble();
        $refusingCache->refusesEveryLockAndCounter = true;
        $holdingCache = new InMemoryLockAndCounterCacheDouble();
        $holdingCache->heldLockKeys = ['agentActivity:lock:42'];

        self::assertFalse($this->canCacheHoldLocks($refusingCache));
        self::assertTrue($this->canCacheHoldLocks($holdingCache), 'a held narrator lock is still a held lock');
        self::assertStringStartsWith('agentActivity:lock:42:probe:', $holdingCache->acquiredLockKeys[0]);
        self::assertSame([], $holdingCache->lockTokensByKey, 'the probe lock is released');
    }

    public function testACacheWhoseLocksThrowNarratesWithoutTheLockAndAHeldLockStillSkips(): void
    {
        $throwingCache = new InMemoryLockAndCounterCacheDouble();
        $throwingCache->throwsOnEveryLockAndCounter = true;
        $holdingCache = new InMemoryLockAndCounterCacheDouble();
        $holdingCache->heldLockKeys = ['agentActivity:lock:42'];
        $freeCache = new InMemoryLockAndCounterCacheDouble();

        $agentActivityLinesService = $this->buildServiceWithoutDependencies();
        $acquireNarratorLock = new ReflectionMethod($agentActivityLinesService, 'acquireNarratorLock');
        $lockWasUnavailable = new ReflectionProperty($agentActivityLinesService, 'lastNarratorLockWasUnavailable');

        self::assertNull($acquireNarratorLock->invoke($agentActivityLinesService, $throwingCache, 'agentActivity:lock:42'));
        self::assertTrue($lockWasUnavailable->getValue($agentActivityLinesService), 'no lock at all: narrate without it');
        self::assertSame([], $throwingCache->acquiredLockKeys, 'canHoldLocks() false: acquireLock() is not called');

        self::assertNull($acquireNarratorLock->invoke($agentActivityLinesService, $holdingCache, 'agentActivity:lock:42'));
        self::assertFalse($lockWasUnavailable->getValue($agentActivityLinesService), 'a held lock is no missing lock: the narration is skipped');

        self::assertNotNull($acquireNarratorLock->invoke($agentActivityLinesService, $freeCache, 'agentActivity:lock:42'));
        self::assertFalse($lockWasUnavailable->getValue($agentActivityLinesService));
    }

    public function testALockThatThrowsAlthoughTheCacheClaimsLocksCountsAsUnavailable(): void
    {
        $throwingCache = new InMemoryLockAndCounterCacheDouble();
        $throwingCache->throwsOnEveryLockAndCounter = true;
        $throwingCache->claimsLocksAlthoughThrowing = true;
        $agentActivityLinesService = $this->buildServiceWithoutDependencies();

        self::assertNull((new ReflectionMethod($agentActivityLinesService, 'acquireNarratorLock'))->invoke($agentActivityLinesService, $throwingCache, 'agentActivity:lock:42'));
        self::assertTrue((new ReflectionProperty($agentActivityLinesService, 'lastNarratorLockWasUnavailable'))->getValue($agentActivityLinesService));
    }

    protected function buildServiceWithoutDependencies(): AgentActivityLinesService
    {
        return new class extends AgentActivityLinesService {
            public function __construct()
            {
            }
        };
    }

    protected function canCacheHoldLocks(InMemoryLockAndCounterCacheDouble $cache): bool
    {
        $agentActivityLinesService = new class extends AgentActivityLinesService {
            public function __construct()
            {
            }
        };
        return (new ReflectionMethod($agentActivityLinesService, 'canCacheHoldLocks'))->invoke($agentActivityLinesService, $cache, 'agentActivity:lock:42');
    }
}
