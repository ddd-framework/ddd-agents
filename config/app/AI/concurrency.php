<?php

declare(strict_types=1);

/**
 * How much of an agent's work runs at once (read per key with Config::getSetting() as `AI.concurrency.<key>`: an
 * application's file at this path sets only the keys it changes; a stage file may change them per stage).
 *
 * `maxConcurrentSubAgents`: the sub-agents WITH A MODEL of one conversation tree that run at once (`delegate` with an
 *   agent task, a tool result's agent tasks); the others wait QUEUED and start as a slot frees
 *   ({@see \DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService::getDelegationConcurrencyCap()}).
 *   Bounds parallel model spend and worker pressure; at least 1.
 * `maxConcurrentToolRuns`: the model-less tool runs of one conversation tree that run at once (`delegate` with
 *   `toolName`, the items of `generateImageSet`, background operations), counted apart from the sub-agents with a model
 *   ({@see \DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService::getToolRunConcurrencyCap()}). Bounds
 *   worker pressure and the provider's rate limits (a failed picture call is tried once more); at least 1. The items of
 *   ONE set (the pictures of a `generateImageSet` call) run inside ONE worker message
 *   ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolRunSetsService}): this cap is then how many of the
 *   set's provider calls run at once (concurrent HTTP), not how many turn workers they take.
 * `maxConcurrentToolRunSetRunners`: the processes that drive the item turns of ONE set at once: the set run's worker
 *   plus helper console processes (`app:agent:run-tool-run-set`,
 *   {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolRunSetsService::startHelperRunnersOfSet()}). An item's
 *   turn after its call stores the picture through the file sink (which waits for the drive's scan) and takes seconds;
 *   one runner drives its turns one after the other, so N runners finish a wave about N times faster. Each runner holds
 *   its share of `maxConcurrentToolRuns` (rounded up) and books its items' calls itself. 1 = every turn in the set
 *   run's worker. Helpers start only where the parallel tool calls can (the console script of
 *   `agentToolCallChildProcess.php`) and on the default database scope. Bounds memory (each helper boots a kernel) and
 *   the drive's concurrent writes; at least 1.
 * `maxConcurrentToolCallChildProcesses`: the child processes of ONE model response that run at once (the fork-join of
 *   the parallel-safe calls, {@see \DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService::getMaxConcurrentChildProcesses()});
 *   the further calls start as a child ends. Bounds memory (each child boots a kernel) and provider rate limits; at
 *   least 1.
 */
return [
    'maxConcurrentSubAgents' => 5,
    'maxConcurrentToolRuns' => 12,
    'maxConcurrentToolRunSetRunners' => 4,
    'maxConcurrentToolCallChildProcesses' => 6,
];
