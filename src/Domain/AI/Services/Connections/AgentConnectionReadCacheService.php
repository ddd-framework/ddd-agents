<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCachedProviderCall;
use DDD\Domain\AI\Entities\Connections\AgentConnectionProviderCall;
use DDD\Domain\AI\Libs\Caches\AgentDatabaseScopeCacheKeys;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * Short-lived cache of provider reads (a search, a list, free/busy). The key is the connection, a generation counter
 * of the connection, the fingerprint of what the reader may see (level and allowlists of its reach,
 * {@see AgentConnectionAccess::fingerprint()}) and the query. Any change of the connection (level, boundaries,
 * release, visibility, pause, disconnect) bumps the generation ({@see invalidateConnection()}), so no reader ever gets
 * a result that its current reach would not give it. Only READ results are cached; a write never is.
 *
 * The generation is a Core cache counter (`increment()` / `getCounter()`, one key space) in the lock and counter cache
 * of the connections ({@see AgentConnectionLockCacheService}). When that cache cannot count (APCu switched off for
 * the CLI), every read goes to the provider: an uncounted generation could not make a stale result unreachable.
 */
class AgentConnectionReadCacheService
{
    public const int DEFAULT_TTL_SECONDS = 120;

    /** @var int How long a generation counter lives without a bump (a fresh one starts at 0 again; results live far shorter) */
    public const int GENERATION_TTL_SECONDS = 86400 * 30;

    /** The provider call, answered from the cache when an equal read of the same reach is cached */
    public function wrap(AgentConnection $agentConnection, string $accessFingerprint, AgentConnectionProviderCall $providerCall): AgentConnectionCachedProviderCall
    {
        return new AgentConnectionCachedProviderCall($this, $agentConnection, $accessFingerprint, $providerCall);
    }

    /** The result of the provider call: the cached one of the connection's current generation, else a fresh one (then cached) */
    public function remember(AgentConnection $agentConnection, string $accessFingerprint, AgentConnectionProviderCall $providerCall, int $ttlSeconds = self::DEFAULT_TTL_SECONDS): mixed
    {
        $generation = $this->findGeneration((int)$agentConnection->id);
        if ($generation === null) {
            return $providerCall();
        }
        $resultCache = $this->getResultCache();
        $cacheKey = AgentDatabaseScopeCacheKeys::buildScopedKey('agentConnectionRead_' . (int)$agentConnection->id . '_' . $generation . '_' . sha1($accessFingerprint . "\n" . $providerCall->method . "\n" . $providerCall->cacheQuery));
        try {
            $cached = $resultCache->get($cacheKey);
        } catch (Throwable) {
            return $providerCall();
        }
        if ($cached !== null && $cached !== false) {
            return $cached;
        }
        $result = $providerCall();
        try {
            $resultCache->set($cacheKey, $result, $ttlSeconds);
        } catch (Throwable) {
            // not cached: the next read asks the provider again
        }
        return $result;
    }

    /** Makes every cached read of the connection unreachable; never throws (a cache that cannot count is never read) */
    public function invalidateConnection(AgentConnection|int $agentConnection): void
    {
        $agentConnectionId = $agentConnection instanceof AgentConnection ? (int)$agentConnection->id : $agentConnection;
        $counterCache = $this->getCounterCache();
        try {
            $counterCache->increment($this->getGenerationKey($agentConnectionId), 1, static::GENERATION_TTL_SECONDS);
        } catch (Throwable) {
            // a cache that cannot count is bypassed by remember(); one that failed now ages its results out with their TTL
        }
    }

    /** The connection's current generation; null when the counter cache cannot count (the read cache is bypassed) */
    protected function findGeneration(int $agentConnectionId): ?int
    {
        $counterCache = $this->getCounterCache();
        if (!$this->getAgentConnectionLockCacheService()->canCacheCount($counterCache)) {
            return null;
        }
        try {
            return $counterCache->getCounter($this->getGenerationKey($agentConnectionId));
        } catch (Throwable) {
            return null;
        }
    }

    protected function getGenerationKey(int $agentConnectionId): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey('agentConnectionReadGeneration_' . $agentConnectionId);
    }

    /** The cache of the generation counters: the lock and counter cache of the connections, shared by every process */
    protected function getCounterCache(): Cache
    {
        return $this->getAgentConnectionLockCacheService()->getLockAndCounterCache();
    }

    /** The cache of the read results: the same cache as the generation counters */
    protected function getResultCache(): Cache
    {
        return $this->getCounterCache();
    }

    protected function getAgentConnectionLockCacheService(): AgentConnectionLockCacheService
    {
        /** @var AgentConnectionLockCacheService $agentConnectionLockCacheService */
        $agentConnectionLockCacheService = DDDService::instance()->getService(AgentConnectionLockCacheService::class);
        return $agentConnectionLockCacheService;
    }
}
