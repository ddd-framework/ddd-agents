<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\OutboundCalls;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A package that keeps answers of an outside service in its process for a few seconds (the drive client's read memo)
 * forgets them when the turn may have changed that service outside this process: after the parallel tool calls of a
 * step ran in child processes (fork-join) and at the start of every step (sub-agents, background jobs and tool runs in
 * other workers report at a step boundary). Called by {@see AgentProcessReadCachesService}; every service carrying the
 * tag takes part.
 *
 * Keep it cheap and local: empty in-memory caches, no call, no query. A write the package makes in this process
 * already empties its own caches; this hook covers writes it cannot see.
 */
#[AutoconfigureTag(AgentProcessReadCachesInvalidator::TAG)]
interface AgentProcessReadCachesInvalidator
{
    public const string TAG = 'ai.agent_process_read_caches_invalidator';

    /**
     * Forgets the answers of outside services kept in this process
     *
     * @param string $reason why ({@see AgentProcessReadCachesService::REASON_STEP_START},
     *     {@see AgentProcessReadCachesService::REASON_FORKED_TOOL_CALLS_JOINED})
     */
    public function forgetProcessReadCaches(string $reason): void;
}
