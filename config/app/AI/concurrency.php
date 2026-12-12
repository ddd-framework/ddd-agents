<?php

declare(strict_types=1);

/**
 * How much of an agent's work runs at once (read per key with Config::getSetting() as `AI.concurrency.<key>`: an
 * application's file at this path sets only the keys it changes; a stage file may change them per stage).
 *
 * `maxConcurrentSubAgents`: the sub-agents of one conversation tree that run at once (`delegate` with `parallelTasks`,
 *   tool runs, a tool result's `delegationTasks`); the others wait QUEUED and start as a slot frees
 *   ({@see \DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService::getDelegationConcurrencyCap()}).
 *   Bounds parallel model spend and worker pressure; at least 1.
 * `maxConcurrentToolCallChildProcesses`: the child processes of ONE model response that run at once (the fork-join of
 *   the parallel-safe calls, {@see \DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService::getMaxConcurrentChildProcesses()});
 *   the further calls start as a child ends. Bounds memory (each child boots a kernel) and provider rate limits; at
 *   least 1.
 */
return [
    'maxConcurrentSubAgents' => 5,
    'maxConcurrentToolCallChildProcesses' => 6,
];
