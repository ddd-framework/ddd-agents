<?php

declare(strict_types=1);

/**
 * What a conversation is optimised for (read per key with Config::getSetting() as `AI.optimisationGoals.<key>`: an
 * application's file at this path sets only the keys it changes; a stage file may change them per stage). The goals
 * are `COST`, `QUALITY`, `SPEED` ({@see \DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoal}),
 * one or more in the order of priority.
 *
 * `default`: the goals of a conversation nobody set goals for (an account with the right `setOptimisationGoals` sets
 *   them per conversation, e.g. ['QUALITY'] or ['SPEED', 'COST']). Empty (the default) = no goal: the model reads no
 *   fact and every default below stays unused — today's behaviour.
 * The maps below are the defaults each goal picks where code chooses one; the most important goal a map covers
 * decides, a goal the map leaves out falls through to the next goal, then to the code's own default:
 * `pictureQuality`: the quality of the picture tools when the call names none (`low`, `medium`, `high`). The first
 *   lever of COST: in picture jobs the pictures usually cost more than the model (dozens of pictures at `medium` cost
 *   more than the model calls of the whole job), so COST picks `low` before any tier choice matters.
 * `contactSheetAbove`: `viewImages` shows more pictures than this as ONE contact sheet (instead of
 *   `AI.fileSources.viewImages.contactSheetAbove`).
 * `fastMode`: whether a call asks for the provider's fast tier (billed above the list price, e.g. 2×) — instead of
 *   "a person is present or the purpose asks"; COST off, SPEED on, so the goal that ranks first decides.
 * `oneHourPromptCache`: false keeps the 5-minute prompt cache for a turn that offers `delegate` (instead of
 *   `AI.contextRetention.oneHourPromptCacheForWaitingTurns`; the one-hour write costs 2× the input rate).
 * `delegationDefaultTier`: the delegation tier of a sub-agent whose request names none (instead of
 *   `AI.delegation.defaultTier`; only a tier the host mapped in `AI.delegation.modelTiers` applies).
 */
return [
    'default' => [],
    'pictureQuality' => ['COST' => 'low', 'SPEED' => 'medium', 'QUALITY' => 'high'],
    'contactSheetAbove' => ['COST' => 2, 'SPEED' => 2, 'QUALITY' => 6],
    'delegationDefaultTier' => ['COST' => 'FAST', 'SPEED' => 'FAST'],
    'fastMode' => ['COST' => false, 'SPEED' => true],
    'oneHourPromptCache' => ['COST' => false],
];
