<?php

declare(strict_types=1);

/**
 * The decision layer defaults of the agent — the package default, read by
 * {@see \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings::current()} as
 * `Config::get('AI.decisionModel')`. An application replaces this file whole with its own
 * `config/app/AI/decisionModel.php` (keys are never merged); the per-conversation run settings come last.
 *
 * `mode`: `off` (no decision call anywhere) / `shadow` (asked, recorded, never applied) / `on`.
 * `sites`: site → `off` / `shadow` / `on`. A site missing here is `off`, except the two skill preload sites, which
 * are `on` unless listed otherwise ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings::DEFAULT_ON_SITES}).
 * The package default asks no decision model: a second application switches the sites on once its model catalog names
 * a decision model.
 */
return [
    'mode' => 'off',
    'sites' => [
        'skillPreload' => 'off',
        'planItemSkillPreload' => 'off',
        'planDynamics' => [
            'askDecisionModel' => false,
            'modelReceivesVerdict' => false,
        ],
    ],
    // the checked stop's mode while `turnClosing` is on: deterministicCounter | decisionModel | counterThenDecisionModel
    'turnClosingMode' => 'deterministicCounter',
    // the decision model of every decision class (a catalog name, read with Config::getSetting(), so a host file
    // without the key keeps this default): null = AIModel::DEFAULT_DECISION_MODEL of mgamadeus/ddd-ai (pinned, moves
    // only with a release). A host that pins another version (e.g. 'TYPESAFE.JEV_1_13' until it has re-measured its
    // thresholds) sets it here; an unknown name is logged once and ignored.
    'model' => null,
    // the tool-result injection screen's threshold (read with Config::getSetting(), so a host file without the key
    // keeps this default): a result whose highest chunk probability is at or above it is flagged, and removed while
    // `toolResultInjection` is on (0.5 keeps the earlier threshold).
    'toolResultInjectionMinimumProbability' => 0.7,
    // the skill preload beside a memory pick (both read with Config::getSetting(), so a host file without the keys keeps
    // these defaults): when the roots pass picks Agent.Memory, the best other offered root of the same distribution is
    // loaded too when its probability is at or above the floor and it is the unique best of the rest — a decision the
    // owner wants noted about a record another skill manages (a declined topic) is recorded with that skill's tool.
    // Only adds a skill, never blocks one; false = the memory skill alone.
    'skillPreloadSecondRootBesideMemory' => true,
    'skillPreloadSecondRootBesideMemoryMinimumProbability' => 0.01,
    // the outage contract: per-call timeout and the shared circuit breaker's open time
    'timeoutSeconds' => 2.0,
    'breakerSeconds' => 60,
];
