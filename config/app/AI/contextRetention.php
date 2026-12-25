<?php

declare(strict_types=1);

/**
 * The context-retention defaults of the agent — the package default, read by
 * {@see \DDD\Domain\AI\Entities\Conversations\Messages\ContextRetentionSettings} as `Config::get('AI.contextRetention')`.
 * An application replaces this file whole with its own `config/app/AI/contextRetention.php` (keys are never merged).
 *
 * `unloadGranularity`: `skill` = a skill leaves with all its tools at once; `tool` = the per-tool cost-benefit score.
 * `skillLoadingStrategy`: `systemPromptSwap` (loaded skills render in the system content) or `conversationAppend`
 * (append-only skill rows inside a prefix epoch, Responses API only; a Chat Completions model falls back to the swap).
 * `rebuildEpochOnSituationChange`, `stateChangeDelivery` (`everyCall` / `onceWhenChanged`),
 * `appendOnlyReachableToolSetCeilingTokens` and `previousReasoningCapTokens`: see the settings class.
 * `previousReasoningCapTokensByAgentWireApi`: the cap of the carry-over `capped` per wire API (`responses`, `messages`),
 * e.g. `['messages' => 12000]`; a wire API without an entry takes `previousReasoningCapTokens`.
 * The cut of `capped`: above max(cap, kept at the last cut + `previousReasoningHeadroomTokensAfterCut`) carried reasoning
 * tokens the older steps lose their reasoning in one block; walking back from the newest step, whole steps are kept
 * until at least `previousReasoningKeptTokensAtCut` tokens and `previousReasoningKeptStepsAtCut` steps. Each of the
 * four numbers is resolved on its own: the conversation's run settings row, else the model's catalog value
 * (`agenticUseCase.previousReasoning` in the AI model catalog), else the entry of the wire API in its
 * `…ByAgentWireApi` map below, else the flat value below. The defaults keep the rule before the three cut settings
 * existed (min 0, 2 steps, headroom 0).
 * `toolDelivery` (`native` / `callTool` / `callToolJsonSchema`, append-only loading only): `callTool` declares the meta
 * tools plus one fixed `call_tool(name, arguments)` and lists a loaded skill's tools as text in its load; `native`
 * declares every tool. `dropColdSkillsAtCompactionRebase`: at the first model call after a compaction, skills unused for
 * `unloadSkillAfterUnusedTurns` owner turns are unloaded once per epoch (needs `unloadGranularity: skill`). Both are
 * stamped on a NEW conversation; a conversation stored without the stamp keeps `native` and unloads nothing.
 *
 * Two limits of the loop, read per key as settings (`Config::getSetting()`: a host file without them keeps these
 * defaults; not stamped, they apply to every conversation at once):
 * `maxIdenticalFailedReads` (default 2): identical failed reads (same tool, same arguments) after which a further
 * identical read is refused with the last failure (`AIConversationToolCallHistory::getMaxIdenticalFailedReads()`).
 * `maxStepsPerTurnCeiling` (default 120): the ceiling of the steps of one turn over every run setting, purpose and
 * delegation (`RunSettings::getMaxStepsPerTurnCeiling()`).
 * `workingTurnMaxSteps` (default 80) and `workingTurnMaxCostUsd` (default 4.00): a WORKING turn — a task plan in the
 * turn or sub-agents it started — gets at least these steps (under the ceiling and a purpose's own ceiling) and, without
 * a cap of its own, this cost brake, its sub-agents' spend included: cheap cached steps of a long job are no reason to
 * stop it, its cost is (`AIConversationTurnBudget::buildForConversation()`).
 * `turnCostReserveShare` (default 0.8): from this share of a turn's cost cap the model is told ONCE to wrap up and
 * report (a `COST_RESERVE` signal); a value outside 0 … 1 (exclusive) switches the note off. Independent of it, a step
 * whose estimate would cross the cap runs as the tool-less closing step, and a spent cap still stops the turn
 * (`AIConversationTurnBudget`). `turnCostStepEstimateMargin` (default 1.5): the estimate is the newest measured step's
 * cost times this factor plus the text added since; the whole context written to the prompt cache again counts only
 * when the cache may have expired (more time since the newest model call than the turn's cache lifetime) or a picture
 * step cut is due on that step (`AIConversationTurnBudget::estimateNextStepCostInUsd()`).
 * `oneHourPromptCacheForWaitingTurns` (default true): a turn whose first Anthropic call offers `delegate` writes its
 * cache entries for one hour instead of five minutes — the wait for the runs it starts would otherwise expire the prefix
 * and the next step writes it again in full. A turn keeps the lifetime its first call chose to its end, chunks included
 * (recorded on the call's request snapshot): a lifetime switched mid-turn reads nothing the calls before it wrote
 * (`AIConversationModelCallsService::findAnthropicPromptCacheWriteTtlOfCall()`).
 */
return [
    'unloadGranularity' => 'skill',
    'skillLoadingStrategy' => 'conversationAppend',
    'rebuildEpochOnSituationChange' => true,
    'stateChangeDelivery' => 'onceWhenChanged',
    'appendOnlyReachableToolSetCeilingTokens' => 55000,
    'previousReasoningCapTokens' => 4000,
    'previousReasoningCapTokensByAgentWireApi' => [],
    'previousReasoningKeptTokensAtCut' => 0,
    'previousReasoningKeptTokensAtCutByAgentWireApi' => [],
    'previousReasoningKeptStepsAtCut' => 2,
    'previousReasoningKeptStepsAtCutByAgentWireApi' => [],
    'previousReasoningHeadroomTokensAfterCut' => 0,
    'previousReasoningHeadroomTokensAfterCutByAgentWireApi' => [],
    'toolDelivery' => 'callTool',
    'dropColdSkillsAtCompactionRebase' => true,
    'maxIdenticalFailedReads' => 2,
    'maxStepsPerTurnCeiling' => 120,
    'workingTurnMaxSteps' => 80,
    'workingTurnMaxCostUsd' => 4.00,
    'turnCostReserveShare' => 0.8,
    'turnCostStepEstimateMargin' => 1.5,
    'oneHourPromptCacheForWaitingTurns' => true,
];
