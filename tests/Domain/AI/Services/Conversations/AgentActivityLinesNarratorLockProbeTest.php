<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Services\Conversations\AgentActivityLinesService;
use DDD\Tests\Agents\Support\Connections\LockCache\InMemoryLockAndCounterCacheDouble;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * The narrator lock of the activity lines tells a cache that refuses every lock (APCu loaded but switched off for the
 * CLI) from a lock another narration holds: only a held lock skips the narration; a refusing cache narrates without it.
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
