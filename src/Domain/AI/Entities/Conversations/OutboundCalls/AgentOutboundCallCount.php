<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\OutboundCalls;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The calls of one route of an outside service a process (or one turn) made
 * ({@see \DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentOutboundCallCountsProvider})
 */
class AgentOutboundCallCount extends ValueObject
{
    /** @var string The service the route belongs to (`clouddrive`) */
    public string $serviceName = '';

    /** @var string The route without ids or query (`GET /nodes/{id}`) */
    public string $routeTemplate = '';

    /** @var int The calls sent (retries included) */
    public int $callCount = 0;

    /** @var int The reads a package's own memo answered without a call (0 where it keeps none) */
    public int $memoHitCount = 0;

    public static function create(string $serviceName, string $routeTemplate, int $callCount, int $memoHitCount = 0): static
    {
        $agentOutboundCallCount = new static();
        $agentOutboundCallCount->serviceName = $serviceName;
        $agentOutboundCallCount->routeTemplate = $routeTemplate;
        $agentOutboundCallCount->callCount = $callCount;
        $agentOutboundCallCount->memoHitCount = $memoHitCount;
        return $agentOutboundCallCount;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->serviceName . ' ' . $this->routeTemplate);
    }
}
