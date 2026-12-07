<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections\LockCache;

use DDD\Domain\AI\Services\Connections\AgentConnectionLockCacheService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSecretPayload;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Infrastructure\Cache\Cache;

/**
 * The Google adapter's token refresh over the cache of a test: the token is always due, a refresh is counted instead
 * of reaching Google, and a wait for the lock is counted instead of slept.
 */
class LockCacheTestGoogleAgentConnectionAdapter extends GoogleAgentConnectionAdapter
{
    public int $refreshes = 0;

    public int $lockWaits = 0;

    public function __construct(public Cache $lockCache)
    {
    }

    public function refreshTokenUnderLockForTest(): AgentConnectionSecretPayload
    {
        return $this->refreshAccessTokenUnderLock();
    }

    protected function refreshAndStoreAccessTokenWhenDue(): AgentConnectionSecretPayload
    {
        $this->refreshes++;
        return new AgentConnectionSecretPayload(['accessToken' => 'access-' . $this->refreshes, 'refreshToken' => 'refresh']);
    }

    protected function isAccessTokenDue(): bool
    {
        return true;
    }

    protected function getRefreshLockCache(): Cache
    {
        return $this->lockCache;
    }

    protected function getAgentConnectionLockCacheService(): AgentConnectionLockCacheService
    {
        return new AgentConnectionLockCacheService();
    }

    protected function waitForRefreshLock(int $milliseconds): void
    {
        $this->lockWaits++;
    }
}
