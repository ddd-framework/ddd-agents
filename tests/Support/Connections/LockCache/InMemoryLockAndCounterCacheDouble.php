<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections\LockCache;

use DDD\Infrastructure\Cache\Apc;
use LogicException;
use RuntimeException;

/**
 * A Core cache in memory with locks, counters and values in their own key spaces, as Core's APCu and Redis caches keep
 * them. `$refusesEveryLockAndCounter` makes it behave like APCu loaded but switched off for the CLI
 * (`apc.enable_cli=0`): every `acquireLock()` answers null, every counter step throws, a value is never kept.
 * `$heldLockKeys` are held by another process; `$releaseHeldLockAfterAcquireTries` lets that holder go after so many
 * refused tries.
 */
class InMemoryLockAndCounterCacheDouble extends Apc
{
    public bool $refusesEveryLockAndCounter = false;

    /** Like Core 3.61.0 with APCu switched off: `canHoldLocks()` / `canCount()` answer false and every lock or counter call throws */
    public bool $throwsOnEveryLockAndCounter = false;

    /** With `$throwsOnEveryLockAndCounter`: `canHoldLocks()` still answers true (a lock server that fails on the call) */
    public bool $claimsLocksAlthoughThrowing = false;

    /** @var string[] Lock keys another process holds */
    public array $heldLockKeys = [];

    /** @var int|null After this many refused tries of a held key, its holder lets go (null = never) */
    public ?int $releaseHeldLockAfterAcquireTries = null;

    /** @var string[] Every key `acquireLock()` was asked for, in order */
    public array $acquiredLockKeys = [];

    /** @var array<string, string> The locks this double handed out: key => token */
    public array $lockTokensByKey = [];

    /** @var string[] The keys of the released locks, in order */
    public array $releasedLockKeys = [];

    /** @var array<string, int> */
    public array $countersByKey = [];

    /** @var array<string, mixed> */
    public array $valuesByKey = [];

    protected int $refusedTriesOfHeldKeys = 0;

    public function __construct()
    {
        parent::__construct([]);
    }

    public function getCacheAdapter(): never
    {
        throw new LogicException('The in-memory lock and counter double has no adapter.');
    }

    public function acquireLock(string $key, int $ttlSeconds): ?string
    {
        $this->acquiredLockKeys[] = $key;
        $this->throwWhenLocksAndCountersAreUnavailable();
        if ($this->refusesEveryLockAndCounter) {
            return null;
        }
        if (in_array($key, $this->heldLockKeys, true)) {
            $this->refusedTriesOfHeldKeys++;
            if ($this->releaseHeldLockAfterAcquireTries === null || $this->refusedTriesOfHeldKeys <= $this->releaseHeldLockAfterAcquireTries) {
                return null;
            }
            $this->heldLockKeys = array_values(array_diff($this->heldLockKeys, [$key]));
        }
        if (isset($this->lockTokensByKey[$key])) {
            return null;
        }
        return $this->lockTokensByKey[$key] = 'token-' . count($this->acquiredLockKeys);
    }

    public function releaseLock(string $key, string $token): bool
    {
        if (($this->lockTokensByKey[$key] ?? null) !== $token) {
            return false;
        }
        unset($this->lockTokensByKey[$key]);
        $this->releasedLockKeys[] = $key;
        return true;
    }

    public function increment(string $key, int $by = 1, ?int $ttl = null): int
    {
        $this->throwWhenLocksAndCountersAreUnavailable();
        if ($this->refusesEveryLockAndCounter) {
            throw new RuntimeException("APCu increment failed for counter '{$key}'.");
        }
        return $this->countersByKey[$key] = ($this->countersByKey[$key] ?? 0) + $by;
    }

    public function getCounter(string $key): int
    {
        $this->throwWhenLocksAndCountersAreUnavailable();
        return $this->refusesEveryLockAndCounter ? 0 : ($this->countersByKey[$key] ?? 0);
    }

    public function deleteCounter(string $key): void
    {
        unset($this->countersByKey[$key]);
    }

    public function get(string ...$keys): mixed
    {
        return $this->refusesEveryLockAndCounter ? null : ($this->valuesByKey[$keys[0]] ?? null);
    }

    public function set(string $key, mixed $value, ?int $ttl = null, bool $deferred = false): void
    {
        if (!$this->refusesEveryLockAndCounter) {
            $this->valuesByKey[$key] = $value;
        }
    }

    public function canHoldLocks(): bool
    {
        return !$this->throwsOnEveryLockAndCounter || $this->claimsLocksAlthoughThrowing;
    }

    public function canCount(): bool
    {
        return !$this->throwsOnEveryLockAndCounter;
    }

    protected function throwWhenLocksAndCountersAreUnavailable(): void
    {
        if ($this->throwsOnEveryLockAndCounter) {
            throw new RuntimeException('APCu is not available: locks and counters are switched off.');
        }
    }
}
