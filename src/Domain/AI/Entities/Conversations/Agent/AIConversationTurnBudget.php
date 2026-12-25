<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The step and cost budget of the CURRENT owner turn — pure over the loaded conversation: its run
 * settings, its task plan, the tool-declared step floor and the turn's initiator. Re-derived at every step boundary
 * (the plan or a tool may raise it mid-turn), so it is built per question, never kept.
 *
 * Steps (plan-adaptive): an explicit {@see RunSettings::$maxStepsPerTurn} (admin task, eval
 * fixture, delegation inherit) always wins; without one, a turn whose task plan was touched THIS turn — or a work-signal
 * turn of an autonomous purpose whose plan still has open items (the re-seeded plan is deliberately unstamped) — scales
 * with the plan's leaf count (base + per item, at least MAX_STEPS, NO step ceiling: the turn's cost cap is the brake);
 * a plan-less turn keeps the interactive default. A floor a TOOL or a loaded skill declared for this turn raises
 * whatever the plan yields, capped at {@see PLANNED_TURN_MAX_STEPS_CEILING}; so do the sub-agents the turn started
 * ({@see findSubAgentsStepFloorOfCurrentTurn()}: base + steps per sub-agent, like a plan of that many items).
 *
 * A purpose may replace the steps per leaf ({@see AIConversationPurpose::$stepsPerPlanItem}) and set a ceiling of its
 * own ({@see AIConversationPurpose::$plannedTurnMaxStepsCeiling}: it caps the plan's steps and a declared floor).
 *
 * Cost: an explicit {@see RunSettings::$maxTurnCostUsd} wins, then the purpose's
 * {@see AIConversationPurpose::$maxTurnCostUsd} (every turn of it); every RAISED turn without one (plan, tool floor, explicit
 * steps) gets {@see PLANNED_TURN_DEFAULT_COST_CAP_USD} as the second brake; a plain interactive turn has no cap.
 *
 * @phpstan-consistent-constructor
 */
class AIConversationTurnBudget extends ValueObject
{
    /** Safety bound on the number of model turns per user message (prevents runaway tool loops); also a worker chunk's size. */
    public const int MAX_STEPS = 12;

    /** Fixed overhead of a planned turn — plan creation, load_skills, delegate collection turns, the final synthesis. */
    public const int PLANNED_TURN_BASE_STEPS = 6;

    /** Steps per plan LEAF item — empirically one work call + its set_task_status tick + an occasional retry/second read. */
    public const int PLANNED_TURN_STEPS_PER_ITEM = 3;

    /**
     * The cap of a step floor a tool or a loaded skill declares. A planned turn's own steps have no ceiling unless its
     * purpose sets one: the turn's cost cap ({@see PLANNED_TURN_DEFAULT_COST_CAP_USD} or the purpose's) is the brake.
     */
    public const int PLANNED_TURN_MAX_STEPS_CEILING = 60;

    /**
     * Default cost ceiling for a raised turn without an explicit maxTurnCostUsd — the raised step budget must never make
     * a premium model silently expensive. CALIBRATION 2.00: 0.50 cut a
     * LEGITIMATE analysis run right before its final synthesis (20 own steps + 4 delegation children ≈ $0.48; the
     * children's spend counts into the turn by design). The SECOND brake behind the step ceiling: it stops a runaway
     * (120 steps × ~$0.05 ≈ $6), never a wide-but-honest analysis with a delegation fan.
     */
    public const float PLANNED_TURN_DEFAULT_COST_CAP_USD = 2.00;

    /** The steps of a working turn when the setting names none ({@see AgentLimitSettings::WORKING_TURN_MAX_STEPS}) */
    public const int WORKING_TURN_DEFAULT_MAX_STEPS = 80;

    /** The cost brake of a working turn when the setting names none ({@see AgentLimitSettings::WORKING_TURN_MAX_COST_USD}) */
    public const float WORKING_TURN_DEFAULT_MAX_COST_USD = 4.00;

    /** The share of the cost cap from which the model is told once to wrap up, when the setting names none ({@see AgentLimitSettings::TURN_COST_RESERVE_SHARE}) */
    public const float DEFAULT_COST_RESERVE_SHARE = 0.8;

    /** The factor on the newest measured step's cost in the next step's estimate, when the setting names none ({@see AgentLimitSettings::TURN_COST_STEP_ESTIMATE_MARGIN}) */
    public const float DEFAULT_STEP_COST_ESTIMATE_MARGIN = 1.5;

    /** @var array<string, int> How long a prompt cache entry lives after its last read, by its write lifetime ({@see AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT} …) */
    public const array PROMPT_CACHE_LIFETIME_SECONDS = [
        AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT => 300,
        AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR => 3600,
        AIModel::PROMPT_CACHE_WRITE_TTL_TWELVE_HOURS => 43200,
    ];

    /** The effective step budget of the whole owner turn, across all of its chunked worker invocations. */
    public int $totalMaxSteps = self::MAX_STEPS;

    /** The effective cost ceiling of the owner turn, null = no cap (a plain interactive turn). */
    public ?float $maxTurnCostUsd = null;

    /**
     * @param int|null $loadedSkillsTurnMinimumSteps the highest `turnMinimumSteps` of the skills loaded now
     *        ({@see \DDD\Domain\AI\Entities\Skills\AISkill::$turnMinimumSteps}); a floor like a tool's, under the same ceiling
     * @param AIConversationPurpose|null $aIConversationPurpose the conversation's purpose: its `stepsPerPlanItem`,
     *        `plannedTurnMaxStepsCeiling` and `maxTurnCostUsd` replace the package defaults (null = the defaults)
     */
    public static function buildForConversation(
        AIConversation $conversation,
        bool $purposeWorksAutonomously,
        ?int $loadedSkillsTurnMinimumSteps = null,
        ?AIConversationPurpose $aIConversationPurpose = null,
    ): static {
        $stepsPerPlanItem = $aIConversationPurpose?->stepsPerPlanItem ?? self::PLANNED_TURN_STEPS_PER_ITEM;
        // a ceiling only the purpose sets; the plan's steps are otherwise unbounded
        $purposeStepsCeiling = $aIConversationPurpose?->plannedTurnMaxStepsCeiling !== null
            ? min(RunSettings::getMaxStepsPerTurnCeiling(), $aIConversationPurpose->plannedTurnMaxStepsCeiling)
            : null;
        $declaredFloorCeiling = $purposeStepsCeiling ?? self::PLANNED_TURN_MAX_STEPS_CEILING;
        $turnBudget = new static();
        $runSettings = isset($conversation->runSettings) ? $conversation->runSettings : null;
        $toolDeclaredFloor = self::combineStepFloors(self::getTurnMinimumStepsDeclaredForCurrentTurn($conversation), $loadedSkillsTurnMinimumSteps);
        // the sub-agents this turn started raise the steps like a plan's items, whatever the model planned; no cost cap
        // follows from it (their own spend, e.g. one image each, would meet the planned turn's default cap)
        $subAgentsFloor = self::findSubAgentsStepFloorOfCurrentTurn($conversation, $stepsPerPlanItem);
        $taskPlanTouchedInCurrentTurn = self::isTaskPlanTouchedInCurrentTurn($conversation);

        if ($runSettings?->maxStepsPerTurn !== null) {
            // clamped here as well as at the DTO ingress — persisted/legacy run settings bypass DTO validation
            $turnBudget->totalMaxSteps = max(1, min(RunSettings::getMaxStepsPerTurnCeiling(), $runSettings->maxStepsPerTurn));
        } else {
            $cappedToolFloor = min($declaredFloorCeiling, max($toolDeclaredFloor ?? 0, $subAgentsFloor ?? 0));
            if (!$taskPlanTouchedInCurrentTurn && !self::workSignalTurnCarriesAnOpenPlan($conversation, $purposeWorksAutonomously)) {
                $turnBudget->totalMaxSteps = max(self::MAX_STEPS, $cappedToolFloor);
            } else {
                $planLeafCount = $conversation->getTaskPlan()?->items?->countLeafItems() ?? 0;
                $plannedSteps = self::PLANNED_TURN_BASE_STEPS + $stepsPerPlanItem * $planLeafCount;
                if ($purposeStepsCeiling !== null) {
                    $plannedSteps = min($purposeStepsCeiling, $plannedSteps);
                }
                $turnBudget->totalMaxSteps = max(self::MAX_STEPS, $cappedToolFloor, $plannedSteps);
            }
            // a WORKING turn (a plan, or sub-agents it started): the cost brake stops it, not a count of cheap steps
            // a purpose that sets its own step budget (steps per item, a ceiling) keeps it
            $purposeSetsItsStepBudget = $aIConversationPurpose?->stepsPerPlanItem !== null || $purposeStepsCeiling !== null;
            if (!$purposeSetsItsStepBudget && self::isWorkingTurn($taskPlanTouchedInCurrentTurn, $subAgentsFloor, $conversation, $purposeWorksAutonomously)) {
                $workingTurnSteps = min(RunSettings::getMaxStepsPerTurnCeiling(), $purposeStepsCeiling ?? PHP_INT_MAX, self::getWorkingTurnMaxSteps());
                $turnBudget->totalMaxSteps = max($turnBudget->totalMaxSteps, $workingTurnSteps);
            }
        }

        if ($runSettings?->maxTurnCostUsd !== null) {
            $turnBudget->maxTurnCostUsd = $runSettings->maxTurnCostUsd;
        } elseif ($aIConversationPurpose?->maxTurnCostUsd !== null) {
            $turnBudget->maxTurnCostUsd = $aIConversationPurpose->maxTurnCostUsd;
        } elseif ($runSettings?->maxStepsPerTurn === null && self::isWorkingTurn($taskPlanTouchedInCurrentTurn, $subAgentsFloor, $conversation, $purposeWorksAutonomously)) {
            $turnBudget->maxTurnCostUsd = self::getWorkingTurnMaxCostUsd();
        } elseif ($runSettings?->maxStepsPerTurn !== null || $taskPlanTouchedInCurrentTurn || $toolDeclaredFloor !== null) {
            $turnBudget->maxTurnCostUsd = self::PLANNED_TURN_DEFAULT_COST_CAP_USD;
        }
        return $turnBudget;
    }

    /** A working turn: a task plan in the current turn (or the open plan of an autonomous work signal), or sub-agents it started */
    public static function isWorkingTurn(bool $taskPlanTouchedInCurrentTurn, ?int $subAgentsFloor, AIConversation $conversation, bool $purposeWorksAutonomously): bool
    {
        return $taskPlanTouchedInCurrentTurn || $subAgentsFloor !== null || self::workSignalTurnCarriesAnOpenPlan($conversation, $purposeWorksAutonomously);
    }

    /** The steps of a working turn: the setting `AI.contextRetention.workingTurnMaxSteps`, else {@see WORKING_TURN_DEFAULT_MAX_STEPS} */
    public static function getWorkingTurnMaxSteps(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::WORKING_TURN_MAX_STEPS, self::WORKING_TURN_DEFAULT_MAX_STEPS, self::MAX_STEPS);
    }

    /**
     * The cost brake the current turn has once it is a working turn (e.g. after the tool runs a picture set starts):
     * an explicit run-settings cap, else the purpose's, else the planned default when the run settings fix the steps,
     * else {@see getWorkingTurnMaxCostUsd()}. Never null: a working turn always has a brake.
     */
    public static function findCostCapOfWorkingTurn(AIConversation $conversation, ?AIConversationPurpose $aIConversationPurpose = null): float
    {
        $runSettings = isset($conversation->runSettings) ? $conversation->runSettings : null;
        if ($runSettings?->maxTurnCostUsd !== null) {
            return (float)$runSettings->maxTurnCostUsd;
        }
        if ($aIConversationPurpose?->maxTurnCostUsd !== null) {
            return (float)$aIConversationPurpose->maxTurnCostUsd;
        }
        return $runSettings?->maxStepsPerTurn !== null ? self::PLANNED_TURN_DEFAULT_COST_CAP_USD : self::getWorkingTurnMaxCostUsd();
    }

    /** The cost brake of a working turn: the setting `AI.contextRetention.workingTurnMaxCostUsd`, else {@see WORKING_TURN_DEFAULT_MAX_COST_USD} */
    public static function getWorkingTurnMaxCostUsd(): float
    {
        return AgentLimitSettings::readFloat(AgentLimitSettings::WORKING_TURN_MAX_COST_USD, self::WORKING_TURN_DEFAULT_MAX_COST_USD, 0.01);
    }

    /**
     * The step floor of the sub-agents the current turn started (`delegate` with `parallelTasks`, the item list of a
     * tool result): {@see PLANNED_TURN_BASE_STEPS} plus `$stepsPerPlanItem` per sub-agent, as a plan of that many items
     * would get; null when the turn started none. Capped with the declared floors.
     */
    public static function findSubAgentsStepFloorOfCurrentTurn(AIConversation $conversation, int $stepsPerPlanItem = self::PLANNED_TURN_STEPS_PER_ITEM): ?int
    {
        if (!isset($conversation->messages)) {
            return null;
        }
        $subAgentsStartedCount = $conversation->messages->buildCurrentTurn()->countSubAgentsStarted();
        return $subAgentsStartedCount > 0 ? self::PLANNED_TURN_BASE_STEPS + $stepsPerPlanItem * $subAgentsStartedCount : null;
    }

    /** The higher of two step floors; null only when neither is declared. */
    public static function combineStepFloors(?int $toolDeclaredFloor, ?int $loadedSkillsFloor): ?int
    {
        if ($toolDeclaredFloor === null) {
            return $loadedSkillsFloor !== null && $loadedSkillsFloor > 0 ? $loadedSkillsFloor : null;
        }
        return $loadedSkillsFloor !== null ? max($toolDeclaredFloor, $loadedSkillsFloor) : $toolDeclaredFloor;
    }

    /**
     * This invocation's step limit from the turn budget: worker invocations stay MAX_STEPS-sized chunks (the yield
     * machinery carries the remainder); sync paths (CLI/eval/HTTP-sync) run the whole remainder inline.
     */
    public function deriveInvocationStepLimit(int $stepsConsumedBeforeInvocation, bool $isWorkerInvocation): int
    {
        $remainingTurnSteps = max(0, $this->totalMaxSteps - $stepsConsumedBeforeInvocation);
        return $isWorkerInvocation ? min(self::MAX_STEPS, $remainingTurnSteps) : $remainingTurnSteps;
    }

    /**
     * {@see deriveInvocationStepLimit()} for a running worker invocation, with ONE step more when its chunk is used up
     * while the task plan of the current turn has no open item: the work is done and the next call writes the final
     * text — a yield there would only add a checkpoint signal and one model call before that text. Granted once per
     * invocation (`$stepsTakenInInvocation` past the chunk ends it), and only while the turn budget has the step.
     */
    public function deriveInvocationStepLimitForFinishedPlan(AIConversation $conversation, int $stepsConsumedBeforeInvocation, bool $isWorkerInvocation, int $stepsTakenInInvocation): int
    {
        $invocationStepLimit = $this->deriveInvocationStepLimit($stepsConsumedBeforeInvocation, $isWorkerInvocation);
        if (!$isWorkerInvocation
            || $stepsTakenInInvocation < $invocationStepLimit
            || $this->totalMaxSteps - $stepsConsumedBeforeInvocation <= $invocationStepLimit
            || !static::isTaskPlanFinishedInCurrentTurn($conversation)
        ) {
            return $invocationStepLimit;
        }
        return $invocationStepLimit + 1;
    }

    /** Whether the current turn carries a task plan ({@see isTaskPlanTouchedInCurrentTurn()}) and none of its items is open. */
    public static function isTaskPlanFinishedInCurrentTurn(AIConversation $conversation): bool
    {
        $taskPlan = $conversation->getTaskPlan();
        return $taskPlan !== null && static::isTaskPlanTouchedInCurrentTurn($conversation) && !$taskPlan->hasOpenItems();
    }

    /**
     * Whether THIS step is the turn's BUDGET CLOSING STEP (moved from the agent loop): the
     * steps consumed in the owner turn are one short of this budget, the turn has no final text (the loop asks), and no
     * closing step was granted for this owner turn yet (the working-state stamp — chunk-proof). A budget of one has no
     * closing step (nothing before it). EVAL-ONLY stage boundary: an
     * eval conversation whose run settings name a tool ends the turn through the SAME closing step once that tool
     * completed in this turn — the replay harness then injects the owner's next message between two build stages.
     * Inert on every real conversation ({@see RunSettings::evalStopAfterToolApplies()} needs the eval marker); never on
     * a delegation child (its text is a verdict to its parent, not an owner message).
     */
    public function isClosingStepDue(AIConversation $conversation): bool
    {
        if (static::isClosingStepGrantedInCurrentTurn($conversation)) {
            return false; // granted once per owner turn, chunk-proof
        }
        $stepsConsumedInTurn = $conversation->messages->buildCurrentTurn()->countModelCallStepsAgainstTheBudget();
        $runSettings = isset($conversation->runSettings) ? $conversation->runSettings : null;
        $evalStopAfterToolName = $runSettings?->evalStopAfterToolName;
        if ($stepsConsumedInTurn >= 1 && $evalStopAfterToolName !== null && !$conversation->isDelegation()
            && $runSettings->evalStopAfterToolApplies($evalStopAfterToolName)
            && $conversation->messages->buildCurrentTurn()->hasCompletedToolCallNamed($evalStopAfterToolName)
        ) {
            return true;
        }
        return $stepsConsumedInTurn >= 1 && $stepsConsumedInTurn === $this->totalMaxSteps - 1;
    }

    /** Whether the turn's closing step was granted already (the working-state stamp of the current turn's initiator; chunk-proof). */
    public static function isClosingStepGrantedInCurrentTurn(AIConversation $conversation): bool
    {
        $currentTurnInitiatorMessageIndex = $conversation->messages->getNewestInitiatorMessageIndex() ?? -1;
        return $conversation->getAgentWorkingState()?->budgetClosingStepTurnInitiatorMessageIndex === $currentTurnInitiatorMessageIndex;
    }

    /**
     * The cost reserve's share of the cap: the setting `AI.contextRetention.turnCostReserveShare`, else
     * {@see DEFAULT_COST_RESERVE_SHARE}. A value outside 0 … 1 (exclusive) switches the wrap-up note off.
     */
    public static function getCostReserveShare(): float
    {
        return AgentLimitSettings::readFloat(AgentLimitSettings::TURN_COST_RESERVE_SHARE, self::DEFAULT_COST_RESERVE_SHARE);
    }

    /**
     * Whether the turn's spend reached the cost reserve: `$turnCostInUsd` at or above the reserve share of the cap
     * (and still below the cap). The loop then tells the model ONCE to wrap up and report
     * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage::SIGNAL_SOURCE_COST_RESERVE}). False
     * without a cap or with the note switched off.
     */
    public function isCostReserveReached(float $turnCostInUsd): bool
    {
        $costReserveShare = static::getCostReserveShare();
        return $this->maxTurnCostUsd !== null
            && $costReserveShare > 0.0 && $costReserveShare < 1.0
            && $turnCostInUsd >= $this->maxTurnCostUsd * $costReserveShare
            && $turnCostInUsd < $this->maxTurnCostUsd;
    }

    /**
     * Whether the next step's worst case (`$worstCaseStepCostInUsd`, {@see estimateWorstCaseStepCostInUsd()}) added to
     * the turn's spend reaches the cap. False without a cap or without an estimate.
     */
    public function wouldStepCrossTheCostCap(float $turnCostInUsd, ?float $worstCaseStepCostInUsd): bool
    {
        return $this->maxTurnCostUsd !== null
            && $worstCaseStepCostInUsd !== null
            && $turnCostInUsd + $worstCaseStepCostInUsd >= $this->maxTurnCostUsd;
    }

    /**
     * Whether THIS step is the turn's closing step because of its cost: the cap is not reached yet, the step's worst
     * case would reach it ({@see wouldStepCrossTheCostCap()}), the turn already made a model call (a turn's first step
     * is never turned into the closing step: it did no work to report on) and no closing step was granted in this
     * owner turn. The step then runs without tools and writes the owner's message, like the step budget's closing step
     * ({@see isClosingStepDue()}), instead of a spent cap ending the turn with the template report.
     */
    public function isCostClosingStepDue(AIConversation $conversation, float $turnCostInUsd, ?float $worstCaseStepCostInUsd): bool
    {
        return $this->maxTurnCostUsd !== null
            && $turnCostInUsd < $this->maxTurnCostUsd
            && $this->wouldStepCrossTheCostCap($turnCostInUsd, $worstCaseStepCostInUsd)
            && $conversation->messages->buildCurrentTurn()->countModelCallStepsAgainstTheBudget() >= 1
            && !static::isClosingStepGrantedInCurrentTurn($conversation);
    }

    /**
     * The factor on the newest measured step's cost in the next step's estimate: the setting
     * `AI.contextRetention.turnCostStepEstimateMargin`, else {@see DEFAULT_STEP_COST_ESTIMATE_MARGIN}; a value below 1
     * counts as 1.
     */
    public static function getStepCostEstimateMargin(): float
    {
        return max(1.0, AgentLimitSettings::readFloat(AgentLimitSettings::TURN_COST_STEP_ESTIMATE_MARGIN, self::DEFAULT_STEP_COST_ESTIMATE_MARGIN));
    }

    /** How long a prompt cache entry written with `$cacheWriteTtl` lives after its last read (an unknown lifetime: the default 5 minutes). */
    public static function findPromptCacheLifetimeSeconds(?string $cacheWriteTtl): int
    {
        return self::PROMPT_CACHE_LIFETIME_SECONDS[$cacheWriteTtl ?? AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT]
            ?? self::PROMPT_CACHE_LIFETIME_SECONDS[AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT];
    }

    /**
     * Whether the prompt cache of the conversation may have expired before the next model call — pure: more time than
     * the lifetime of `$cacheWriteTtl` ({@see findPromptCacheLifetimeSeconds()}) passed between the newest model call
     * (the newest row stamped with its usage: its request snapshot's `sentAt`, else the row's creation time) and
     * `$nowUnixSeconds`. False when no call is stamped or its time is unknown.
     *
     * @param AIConversationMessage[] $contextRows the rows of the context, oldest first
     */
    public static function isPromptCacheExpiredBeforeNextStep(array $contextRows, ?string $cacheWriteTtl, int $nowUnixSeconds): bool
    {
        $newestStampedRow = static::findNewestRowStampedWithUsage($contextRows);
        if ($newestStampedRow === null) {
            return false;
        }
        $newestCallSentAt = (isset($newestStampedRow->requestSnapshot) ? $newestStampedRow->requestSnapshot->sentAt : null)
            ?? $newestStampedRow->getCreatedTime();
        if ($newestCallSentAt === null) {
            return false;
        }
        return $nowUnixSeconds - $newestCallSentAt->getTimestamp() > static::findPromptCacheLifetimeSeconds($cacheWriteTtl);
    }

    /**
     * The estimate of the next model call in USD — pure. The steady case: the cost of the newest measured step (the
     * newest row stamped with its usage: its `costInUSD`, else its tokens at the model's prices) times `$margin`
     * ({@see getStepCostEstimateMargin()}), plus the text of the rows after that call written to the prompt cache
     * (characters / 4 at the model's write price; pictures not counted). With `$countsFullContextRewrite` — the cache
     * may have expired ({@see isPromptCacheExpiredBeforeNextStep()}) or a picture step cut is due on this call while the
     * picture anchor is off ({@see AgentModelInput::isPictureStepCutDueOnNextCall()}) — the whole context written again
     * ({@see estimateWorstCaseStepCostInUsd()}) counts when it is larger. Null without a stamped call, or without a
     * measured cost and a priced model.
     *
     * @param AIConversationMessage[] $contextRows the rows of the context, oldest first
     */
    public static function estimateNextStepCostInUsd(
        array $contextRows,
        ?AIModel $aiModel,
        string $cacheWriteTtl,
        bool $countsFullContextRewrite,
        float $margin = self::DEFAULT_STEP_COST_ESTIMATE_MARGIN
    ): ?float {
        $contextRows = array_values($contextRows);
        $newestStampedRow = static::findNewestRowStampedWithUsage($contextRows);
        if ($newestStampedRow === null) {
            return null;
        }
        $hasPricedModel = $aiModel !== null && isset($aiModel->settings);
        $measuredStepCostInUsd = ($newestStampedRow->costInUSD ?? 0.0) > 0.0 ? (float)$newestStampedRow->costInUSD : null;
        if ($measuredStepCostInUsd === null && $hasPricedModel) {
            $measuredStepCostInUsd = $aiModel->calculateEstimatedCostAmount(
                max(0, (int)$newestStampedRow->inputTokens),
                max(0, (int)($newestStampedRow->outputTokens ?? 0)),
                null,
                max(0, (int)($newestStampedRow->cachedInputTokens ?? 0)),
                0,
                max(0, (int)($newestStampedRow->cacheWriteTokens ?? 0)),
                $cacheWriteTtl
            );
        }
        $steadyStepCostInUsd = null;
        if ($measuredStepCostInUsd !== null) {
            $addedTokens = intdiv(static::countCharactersAfterRow($contextRows, $newestStampedRow), 4);
            $addedTextCostInUsd = $hasPricedModel && $addedTokens > 0
                ? ($aiModel->calculateEstimatedCostAmount($addedTokens, 0, null, 0, 0, $addedTokens, $cacheWriteTtl) ?? 0.0)
                : 0.0;
            $steadyStepCostInUsd = $measuredStepCostInUsd * max(1.0, $margin) + $addedTextCostInUsd;
        }
        if (!$countsFullContextRewrite) {
            return $steadyStepCostInUsd;
        }
        $fullRewriteCostInUsd = static::estimateWorstCaseStepCostInUsd($contextRows, $aiModel, $cacheWriteTtl);
        if ($fullRewriteCostInUsd === null || $steadyStepCostInUsd === null) {
            return $fullRewriteCostInUsd ?? $steadyStepCostInUsd;
        }
        return max($steadyStepCostInUsd, $fullRewriteCostInUsd);
    }

    /**
     * The full rewrite of the next model call in USD — pure (counted by {@see estimateNextStepCostInUsd()} only when the
     * cache may have expired or a picture step cut is due): the whole context written to the prompt cache again at the
     * model's write price ({@see AIModel::calculateEstimatedCostAmount()} with every input token written for
     * `$cacheWriteTtl`), plus the previous call's output once more. The context is the input of the newest call
     * stamped with its usage (its `inputTokens`: the uncached part plus what it read and wrote) plus that call's output
     * and the text of every row after it (characters / 4; pictures are not counted). Null without a stamped call, a
     * model or a price — the caller then has only the spent cap as its brake.
     *
     * @param AIConversationMessage[] $contextRows the rows of the context, oldest first
     */
    public static function estimateWorstCaseStepCostInUsd(array $contextRows, ?AIModel $aiModel, string $cacheWriteTtl = AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT): ?float
    {
        if ($aiModel === null || !isset($aiModel->settings)) {
            return null;
        }
        $contextRows = array_values($contextRows);
        $newestStampedRow = static::findNewestRowStampedWithUsage($contextRows);
        if ($newestStampedRow === null) {
            return null;
        }
        $previousOutputTokens = max(0, (int)($newestStampedRow->outputTokens ?? 0));
        $charactersAfterTheCall = static::countCharactersAfterRow($contextRows, $newestStampedRow);
        $inputTokens = (int)$newestStampedRow->inputTokens + $previousOutputTokens + intdiv($charactersAfterTheCall, 4);
        return $aiModel->calculateEstimatedCostAmount($inputTokens, $previousOutputTokens, null, 0, 0, $inputTokens, $cacheWriteTtl);
    }

    /**
     * The newest row of the context a model call stamped with its usage (`inputTokens` > 0), or null.
     *
     * @param AIConversationMessage[] $contextRows the rows of the context, oldest first
     */
    public static function findNewestRowStampedWithUsage(array $contextRows): ?AIConversationMessage
    {
        $contextRows = array_values($contextRows);
        for ($position = count($contextRows) - 1; $position >= 0; $position--) {
            if (($contextRows[$position]->inputTokens ?? 0) > 0) {
                return $contextRows[$position];
            }
        }
        return null;
    }

    /**
     * The characters of the text, the tool results and the call arguments of the rows after `$stampedRow`.
     *
     * @param AIConversationMessage[] $contextRows the rows of the context, oldest first
     */
    protected static function countCharactersAfterRow(array $contextRows, AIConversationMessage $stampedRow): int
    {
        $contextRows = array_values($contextRows);
        $stampedPosition = array_search($stampedRow, $contextRows, true);
        if ($stampedPosition === false) {
            return 0;
        }
        $charactersAfterTheCall = 0;
        for ($position = $stampedPosition + 1; $position < count($contextRows); $position++) {
            $contextRow = $contextRows[$position];
            $charactersAfterTheCall += strlen((string)($contextRow->message ?? ''));
            if (isset($contextRow->toolCall)) {
                $charactersAfterTheCall += strlen((string)($contextRow->toolCall->result ?? ''));
                $charactersAfterTheCall += strlen((string)json_encode($contextRow->toolCall->arguments));
            }
        }
        return $charactersAfterTheCall;
    }

    /**
     * Whether the CURRENT turn carries the task plan — the staleness predicate the checked stop arms on: a plan exists
     * AND its stamp matches the current turn's initiator. A leftover plan from an earlier run never counts.
     */
    public static function isTaskPlanTouchedInCurrentTurn(AIConversation $conversation): bool
    {
        $taskPlan = $conversation->getTaskPlan();
        return $taskPlan !== null
            && $taskPlan->wasUpdatedInTurn($conversation->messages->getNewestInitiatorMessageIndex() ?? -1);
    }

    /**
     * A WORK-SIGNAL turn of an AUTONOMOUS purpose whose plan still has open items counts as a planned turn although the
     * plan is unstamped: the re-seeded build plan is deliberately not stamped (seed = found, not written), so until the
     * first accepted tick the turn ran on the interactive default (in one run: "Turn step budget reached" after the
     * brief, theme and plan stages, the page writes never started). The seed IS the plan of this turn.
     */
    public static function workSignalTurnCarriesAnOpenPlan(AIConversation $conversation, bool $purposeWorksAutonomously): bool
    {
        $taskPlan = $conversation->getTaskPlan();
        return $taskPlan !== null
            && $taskPlan->hasOpenItems()
            && $conversation->messages->hasWorkSignalAsNewestInboundMessage()
            && $purposeWorksAutonomously;
    }

    /**
     * The step floor a TOOL declared for the CURRENT turn (`turnMinimumSteps` on a completed tool result), or null — a
     * floor stamped for an earlier turn never counts (the same staleness rule as the plan's).
     */
    public static function getTurnMinimumStepsDeclaredForCurrentTurn(AIConversation $conversation): ?int
    {
        $agentWorkingState = $conversation->getAgentWorkingState();
        if ($agentWorkingState === null || $agentWorkingState->turnMinimumSteps === null) {
            return null;
        }
        $currentTurnInitiatorMessageIndex = $conversation->messages->getNewestInitiatorMessageIndex() ?? -1;
        return $agentWorkingState->turnMinimumStepsTurnInitiatorMessageIndex === $currentTurnInitiatorMessageIndex
            ? $agentWorkingState->turnMinimumSteps
            : null;
    }
}
