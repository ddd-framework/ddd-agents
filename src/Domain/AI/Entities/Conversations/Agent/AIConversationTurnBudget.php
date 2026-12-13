<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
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
        $currentTurnInitiatorMessageIndex = $conversation->messages->getNewestInitiatorMessageIndex() ?? -1;
        $agentWorkingState = $conversation->getAgentWorkingState();
        if ($agentWorkingState?->budgetClosingStepTurnInitiatorMessageIndex === $currentTurnInitiatorMessageIndex) {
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
