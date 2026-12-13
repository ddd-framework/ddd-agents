<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\OutboundCalls;

use DDD\Domain\AI\Entities\Conversations\OutboundCalls\AgentOutboundCallCount;
use DDD\Domain\AI\Entities\Conversations\OutboundCalls\AgentOutboundCallCounts;
use DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentOutboundCallCountsProvider;
use RuntimeException;

/** A provider whose counts a test sets (route → calls), or that fails */
class FixedAgentOutboundCallCountsProvider implements AgentOutboundCallCountsProvider
{
    /** @var array<string, int> */
    public array $callCountsByRoute = [];

    public bool $fails = false;

    public function findOutboundCallCountsOfProcess(): AgentOutboundCallCounts
    {
        if ($this->fails) {
            throw new RuntimeException('counts unavailable');
        }
        $agentOutboundCallCounts = new AgentOutboundCallCounts();
        foreach ($this->callCountsByRoute as $routeTemplate => $callCount) {
            $agentOutboundCallCount = AgentOutboundCallCount::create('clouddrive', $routeTemplate, $callCount, 1);
            $agentOutboundCallCounts->add($agentOutboundCallCount);
        }
        return $agentOutboundCallCounts;
    }
}
