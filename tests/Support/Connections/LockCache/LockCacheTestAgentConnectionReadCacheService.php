<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections\LockCache;

use DDD\Domain\AI\Services\Connections\AgentConnectionLockCacheService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReadCacheService;
use DDD\Infrastructure\Cache\Cache;

/** The read cache over the cache of a test */
class LockCacheTestAgentConnectionReadCacheService extends AgentConnectionReadCacheService
{
    public function __construct(public Cache $counterCache)
    {
    }

    protected function getCounterCache(): Cache
    {
        return $this->counterCache;
    }

    protected function getAgentConnectionLockCacheService(): AgentConnectionLockCacheService
    {
        return new AgentConnectionLockCacheService();
    }
}
