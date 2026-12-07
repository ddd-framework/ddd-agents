<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Infrastructure\Cache\Cache;
use Throwable;

/**
 * The cache of the locks and counters of the connections (the token refresh lock of an OAuth adapter, the generation
 * counter of {@see AgentConnectionReadCacheService}), and whether it can hold them.
 *
 * The group, in this order: `AI.agentConnections.lockCacheGroup` when set; the `redis` group (Redis or Valkey) when it
 * is configured; Core's default group. A cache may still refuse every lock and counter: APCu is loaded but switched
 * off for the CLI (`apc.enable_cli=0`, PHP's default), so a worker gets no lock and every counter step throws. The
 * probes ({@see canCacheHoldLocks()}, {@see canCacheCount()}) tell that apart from a lock another process holds.
 */
class AgentConnectionLockCacheService
{
    public const string PROBE_KEY_PREFIX = 'agentConnectionCacheProbe.';

    /**
     * @var array<int, bool> The cache instances that took the lock probe (only a yes is kept: a refusal or an outage is
     * probed again next time)
     */
    protected array $canHoldLocksByCacheObjectId = [];

    /** @var array<int, bool> The cache instances that kept the probe counter (only a yes is kept) */
    protected array $canCountByCacheObjectId = [];

    /** The cache of the locks and counters of the connections */
    public function getLockAndCounterCache(): Cache
    {
        return Cache::instance($this->resolveLockAndCounterCacheGroup());
    }

    /** The configured group; else `redis` when configured; else null (Core's default group) */
    public function resolveLockAndCounterCacheGroup(): ?string
    {
        $configuredCacheGroup = $this->getAgentConnectionsConfiguration()->getLockCacheGroup();
        if ($configuredCacheGroup !== null) {
            return $configuredCacheGroup;
        }
        return $this->isCacheGroupConfigured(Cache::CACHE_GROUP_REDIS) ? Cache::CACHE_GROUP_REDIS : null;
    }

    /**
     * Whether the cache takes a lock at all: a probe lock under a key nobody else uses, released right away. False when
     * it refuses the probe or throws.
     */
    public function canCacheHoldLocks(Cache $cache): bool
    {
        $cacheObjectId = spl_object_id($cache);
        if (isset($this->canHoldLocksByCacheObjectId[$cacheObjectId])) {
            return $this->canHoldLocksByCacheObjectId[$cacheObjectId];
        }
        $probeKey = static::PROBE_KEY_PREFIX . 'lock.' . bin2hex(random_bytes(8));
        try {
            $probeToken = $cache->acquireLock($probeKey, 1);
            if ($probeToken !== null) {
                $cache->releaseLock($probeKey, $probeToken);
            }
            $canHoldLocks = $probeToken !== null;
        } catch (Throwable) {
            $canHoldLocks = false;
        }
        if ($canHoldLocks) {
            $this->canHoldLocksByCacheObjectId[$cacheObjectId] = true;
        }
        return $canHoldLocks;
    }

    /**
     * Whether the cache keeps counters: a probe counter under a key nobody else uses, stepped once, read back and
     * deleted. False when a step throws or the read does not see it.
     */
    public function canCacheCount(Cache $cache): bool
    {
        $cacheObjectId = spl_object_id($cache);
        if (isset($this->canCountByCacheObjectId[$cacheObjectId])) {
            return $this->canCountByCacheObjectId[$cacheObjectId];
        }
        $probeKey = static::PROBE_KEY_PREFIX . 'counter.' . bin2hex(random_bytes(8));
        try {
            $cache->increment($probeKey, 1, 5);
            $canCount = $cache->getCounter($probeKey) === 1;
            $cache->deleteCounter($probeKey);
        } catch (Throwable) {
            $canCount = false;
        }
        if ($canCount) {
            $this->canCountByCacheObjectId[$cacheObjectId] = true;
        }
        return $canCount;
    }

    protected function getAgentConnectionsConfiguration(): AgentConnectionsConfiguration
    {
        return AgentConnectionsConfiguration::current();
    }

    /** Whether Core has settings for the group (else `Cache::instance()` answers the default APCu group for it) */
    protected function isCacheGroupConfigured(string $cacheGroup): bool
    {
        return Cache::getCacheConfig($cacheGroup) !== [];
    }
}
