<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\OutboundCalls;

use DDD\Domain\AI\Entities\Conversations\OutboundCalls\AgentOutboundCallCounts;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A package whose tools call an outside service (the drive, a browser service) counts its calls of this process by
 * route; the turn takes the counts at its start and at its end, and its `turnEnd` event carries the difference
 * ({@see AgentOutboundCallCountsService}), so a host sees which routes one turn used. Every service carrying the tag
 * contributes.
 *
 * Keep it cheap: counters the package keeps in memory anyway, no call and no query. The counts only ever grow in a
 * process (a turn takes differences); never a route with an id, a name or a query in it (`GET /nodes/{id}`).
 */
#[AutoconfigureTag(AgentOutboundCallCountsProvider::TAG)]
interface AgentOutboundCallCountsProvider
{
    public const string TAG = 'ai.agent_outbound_call_counts_provider';

    /** The calls of this process since it started, by route, each with the provider's service name (`clouddrive`) */
    public function findOutboundCallCountsOfProcess(): AgentOutboundCallCounts;
}
