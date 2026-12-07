<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Agents;

use DDD\Infrastructure\Cache\Cache;
use DDD\Presentation\Mcp\Client\Agents\AgentUIMCPPackage;

/** The Agent.UI package over a shared cache the test sets, instead of the realtime channel's. */
class SharedCacheAgentUIMCPPackage extends AgentUIMCPPackage
{
    public static ?Cache $sharedCacheOfTheTest = null;

    protected static function getSharedCache(): ?Cache
    {
        return static::$sharedCacheOfTheTest;
    }
}
