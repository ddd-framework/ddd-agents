<?php

declare(strict_types=1);

/**
 * The models of sub-agents (read per key with Config::getSetting() as `AI.delegation.<key>`: an application's file at
 * this path sets only the keys it changes; a stage file may change them per stage).
 *
 * `modelTiers`: the model of each delegation tier, from the host's own model list — `FAST`, `BALANCED`, `STRONG`
 *   ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTier}) => a model name of the
 *   catalog, e.g. `['FAST' => '<small model>', 'BALANCED' => '<mid model>', 'STRONG' => '<top model>']`. Empty (the
 *   default) = no tiers: `delegate` offers no `tier` and every sub-agent runs on its parent's model, as before. A tier
 *   left out is unmapped. `app:agent:check-installation` checks every model name against the catalog.
 * `defaultTier`: the tier of a sub-agent whose request names none; null = the parent's model.
 * `subAgentStartSeconds`: the fixed seconds a sub-agent costs before its first step (seed, queue, worker start, the
 *   first model call's warm-up), told to the model so it delegates only when the saved work outweighs it.
 */
return [
    'modelTiers' => [],
    'defaultTier' => null,
    'subAgentStartSeconds' => 8,
];
