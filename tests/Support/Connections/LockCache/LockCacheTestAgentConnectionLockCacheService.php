<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections\LockCache;

use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\AgentConnectionLockCacheService;

/** The lock and counter cache service with a configuration and the configured cache groups of a test */
class LockCacheTestAgentConnectionLockCacheService extends AgentConnectionLockCacheService
{
    /** @var array<string, mixed> The `AI.agentConnections` configuration of the test */
    public array $configuration = [];

    /** @var string[] The cache groups Core has settings for */
    public array $configuredCacheGroups = [];

    protected function getAgentConnectionsConfiguration(): AgentConnectionsConfiguration
    {
        return AgentConnectionsConfiguration::fromArray($this->configuration);
    }

    protected function isCacheGroupConfigured(string $cacheGroup): bool
    {
        return in_array($cacheGroup, $this->configuredCacheGroups, true);
    }
}
