<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionInboundDroppedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionDroppedInboundsService;
use DDD\Infrastructure\Cache\Cache;
use Error;

/**
 * The service on a process without a usable cache (no group configured and no APCu: Core falls back to Apc, whose
 * functions are missing): every cache read and write fails; the issues log warnings are recorded instead of written.
 */
class UnavailableCacheAgentConnectionDroppedInboundsService extends AgentConnectionDroppedInboundsService
{
    /** @var AgentConnectionInboundDroppedException[] the warnings written, in their order */
    public array $loggedWarnings = [];

    public function findCacheGroup(): ?string
    {
        return null;
    }

    protected function getCache(): Cache
    {
        throw new Error('Call to undefined function apcu_fetch()');
    }

    protected function logIssuesWarning(AgentConnectionInboundDroppedException $agentConnectionInboundDroppedException, array $context, string $section): void
    {
        $this->loggedWarnings[] = $agentConnectionInboundDroppedException;
    }
}
