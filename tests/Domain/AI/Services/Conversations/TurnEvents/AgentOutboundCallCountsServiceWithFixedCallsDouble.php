<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\TurnEvents;

use DDD\Domain\AI\Entities\Conversations\OutboundCalls\AgentOutboundCallCounts;
use DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentOutboundCallCountsService;

/** The counts service answering the test's calls since the run's start (null = nothing called). */
class AgentOutboundCallCountsServiceWithFixedCallsDouble extends AgentOutboundCallCountsService
{
    /** @var array<string, mixed>|null */
    public ?array $outboundCalls = null;

    public function buildOutboundCallsSinceForEvent(?AgentOutboundCallCounts $countsAtRunStart): ?array
    {
        return $this->outboundCalls;
    }
}
