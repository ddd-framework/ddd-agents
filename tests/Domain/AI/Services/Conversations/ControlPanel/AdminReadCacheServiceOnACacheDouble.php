<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentAdminReadCacheService;
use DDD\Infrastructure\Cache\Cache;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\InMemoryCacheGroupDouble;
use Throwable;

/** The cache of the admin reads on an in-memory cache group, counting the logged cache failures. */
class AdminReadCacheServiceOnACacheDouble extends AgentAdminReadCacheService
{
    public InMemoryCacheGroupDouble $cacheDouble;

    public int $loggedCacheFailures = 0;

    public function __construct()
    {
        $this->cacheDouble = new InMemoryCacheGroupDouble();
    }

    protected function getCache(): Cache
    {
        return $this->cacheDouble;
    }

    protected function logCacheFailureOnce(Throwable $cacheError): void
    {
        if ($this->isCacheFailureLogged) {
            return;
        }
        $this->isCacheFailureLogged = true;
        $this->loggedCacheFailures++;
    }
}
