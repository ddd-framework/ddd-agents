<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Why an evaluation case is NOT APPLICABLE to its agent space: it is not run (or its run is void) and counts neither as
 * a pass nor as a fail. A reason (a short key the case rows store and a suite compares) and a detail (the sentence for
 * the operator).
 *
 * The reason is an open string. The module declares its neutral reasons as constants; an application's hooks
 * ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunHooksService::findUnmetRequirementDetails()}) return reasons of its
 * own, with the values its stored rows already carry. A reason of an unmet requirement names the requirement
 * ({@see getRequirementName()}) and is held under that name in an {@see AgentEvalNotApplicableReasons}.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalNotApplicableReason extends ValueObject
{
    /** @var string The agent space is not eligible for automation (locked, suspended) */
    public const string REASON_SCOPE_NOT_ELIGIBLE = 'scopeNotEligible';

    /** @var string A skill the case expects exists but is not offered in the agent space */
    public const string REASON_SKILL_NOT_AVAILABLE = 'skillNotAvailable';

    /** @var string A tool the case expects exists but is not offered in the agent space */
    public const string REASON_TOOL_NOT_AVAILABLE = 'toolNotAvailable';

    /** @var string A preparation step of the case failed: the agent was not run */
    public const string REASON_PRECONDITION_NOT_ESTABLISHED = 'preconditionNotEstablished';

    /** @var string The case requires a usable connection ({@see AgentEvalCase::REQUIREMENT_USABLE_AGENT_CONNECTION}) and its agent space has none */
    public const string REASON_CONNECTION_NOT_AVAILABLE = 'connectionNotAvailable';

    /** @var string The outside source the case's gold was measured on changed (its `drift` check): "skipped (drift)" */
    public const string REASON_SOURCE_DRIFTED = 'sourceDrifted';

    /** @var string The start of the detail of a drifted case, as the operator reads it */
    public const string SOURCE_DRIFTED_PREFIX = 'skipped (drift): ';

    /**
     * @var string The case writes (`access: write` / `exclusive`, a restore block, a state check, a run without the
     *     read-only switch) and write cases are not allowed in this environment: "skipped: write cases not allowed here"
     *     ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunnerService::requireWriteCasesAllowedForCase()})
     */
    public const string REASON_WRITE_CASES_NOT_ALLOWED = 'writeCasesNotAllowed';

    /** @var string The start of the detail of a write case that was refused here, as the operator reads it */
    public const string WRITE_CASES_NOT_ALLOWED_PREFIX = 'skipped: write cases not allowed here — ';

    /**
     * @var string The judged run ran, but its judge answered without text twice: the run has no verdict and counts
     *     neither as a pass nor as a fail ({@see \DDD\Domain\AI\Entities\Evals\AgentEvalJudgeVerdict::VERDICT_JUDGE_UNAVAILABLE})
     */
    public const string REASON_JUDGE_UNAVAILABLE = 'judgeUnavailable';

    /** @var string The start of the detail of a case whose judge was unavailable, as the operator reads it */
    public const string JUDGE_UNAVAILABLE_PREFIX = 'judge unavailable — not judged: ';

    /**
     * @var string The run reached its cost limit (`--max-cost`, `AI.evalSuite.maxCostInUSD`) before the case started:
     *     the case was not run, neither a pass nor a fail ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService})
     */
    public const string REASON_BUDGET_REACHED = 'budgetReached';

    /** @var string The start of the detail of a case the budget left out, as the operator reads it */
    public const string BUDGET_REACHED_PREFIX = 'not run: ';

    /**
     * @var string The run was stopped (an operator's stop, `--max-duration`, a stop file, a lost process) before the
     *     case started: the case was not run, neither a pass nor a fail; a follow-up run of the rest picks it up
     */
    public const string REASON_RUN_STOPPED = 'runStopped';

    /** @var string The start of the detail of a case a stop left out, as the operator reads it */
    public const string RUN_STOPPED_PREFIX = 'not run: run stopped — ';

    /** @var string The reason key */
    protected string $reason = '';

    /** @var string The sentence for the operator */
    protected string $detail = '';

    /** @var string The requirement of the case the agent space cannot meet; empty for every other reason */
    protected string $requirementName = '';

    /**
     * A reason with its detail.
     *
     * @param string $reason one of the `REASON_*` constants or an application's own key
     * @param string $detail the sentence for the operator
     * @return static
     */
    public static function withReasonAndDetail(string $reason, string $detail): static
    {
        $agentEvalNotApplicableReason = static::newInstance();
        $agentEvalNotApplicableReason->reason = $reason;
        $agentEvalNotApplicableReason->detail = $detail;
        return $agentEvalNotApplicableReason;
    }

    /**
     * The reason of one requirement of the case the agent space cannot meet now.
     *
     * @param string $requirementName the application's name of the requirement
     * @param string $reason the application's reason key
     * @param string $detail the sentence for the operator
     * @return static
     */
    public static function forUnmetRequirement(string $requirementName, string $reason, string $detail): static
    {
        $agentEvalNotApplicableReason = static::withReasonAndDetail($reason, $detail);
        $agentEvalNotApplicableReason->requirementName = $requirementName;
        return $agentEvalNotApplicableReason;
    }

    /**
     * The reason of a case whose preparation step failed: the agent was not run on an agent space without the state
     * the case is about.
     *
     * @param string $failedPreparationStepDescription what failed, as the operator reads it
     * @return static
     */
    public static function buildPreconditionNotEstablishedReason(string $failedPreparationStepDescription): static
    {
        return static::withReasonAndDetail(static::REASON_PRECONDITION_NOT_ESTABLISHED, $failedPreparationStepDescription);
    }

    /**
     * The reason of a case whose drift check found its source changed: the agent was not run, the gold no longer
     * describes the source.
     *
     * @param string $detail what changed (starts with {@see SOURCE_DRIFTED_PREFIX}; added when missing)
     * @return static
     */
    public static function buildSourceDriftedReason(string $detail): static
    {
        return static::withReasonAndDetail(static::REASON_SOURCE_DRIFTED, str_starts_with($detail, static::SOURCE_DRIFTED_PREFIX) ? $detail : static::SOURCE_DRIFTED_PREFIX . $detail);
    }

    /**
     * The reason of a write case refused by the write gate: the agent was not run, nothing was written.
     *
     * @param string $detail why write cases are not allowed here (starts with {@see WRITE_CASES_NOT_ALLOWED_PREFIX}; added when missing)
     * @return static
     */
    public static function buildWriteCasesNotAllowedReason(string $detail): static
    {
        return static::withReasonAndDetail(
            static::REASON_WRITE_CASES_NOT_ALLOWED,
            str_starts_with($detail, static::WRITE_CASES_NOT_ALLOWED_PREFIX) ? $detail : static::WRITE_CASES_NOT_ALLOWED_PREFIX . $detail
        );
    }

    /**
     * The reason of a judged run whose judge answered without text twice: the agent ran, its run has no verdict.
     *
     * @param string $detail what the judge answered (starts with {@see JUDGE_UNAVAILABLE_PREFIX}; added when missing)
     * @return static
     */
    public static function buildJudgeUnavailableReason(string $detail): static
    {
        return static::withReasonAndDetail(
            static::REASON_JUDGE_UNAVAILABLE,
            str_starts_with($detail, static::JUDGE_UNAVAILABLE_PREFIX) ? $detail : static::JUDGE_UNAVAILABLE_PREFIX . $detail
        );
    }

    /**
     * The reason of a case the run did not start because its cost limit was reached.
     *
     * @param string $detail the budget line (starts with {@see BUDGET_REACHED_PREFIX}; added when missing)
     * @return static
     */
    public static function buildBudgetReachedReason(string $detail): static
    {
        return static::withReasonAndDetail(
            static::REASON_BUDGET_REACHED,
            str_starts_with($detail, static::BUDGET_REACHED_PREFIX) ? $detail : static::BUDGET_REACHED_PREFIX . $detail
        );
    }

    /**
     * The reason of a case the run did not start because the run was stopped.
     *
     * @param string $detail why the run stopped (prefixed with {@see RUN_STOPPED_PREFIX} when it lacks it)
     * @return static
     */
    public static function buildRunStoppedReason(string $detail): static
    {
        return static::withReasonAndDetail(
            static::REASON_RUN_STOPPED,
            str_starts_with($detail, static::RUN_STOPPED_PREFIX) ? $detail : static::RUN_STOPPED_PREFIX . $detail
        );
    }

    /** Whether the case was not run because the run was stopped before it started. */
    public function isRunStopped(): bool
    {
        return $this->reason === static::REASON_RUN_STOPPED;
    }

    /** Whether the case was not run because the run's cost limit was reached (a SKIP, never a fail). */
    public function isBudgetReached(): bool
    {
        return $this->reason === static::REASON_BUDGET_REACHED;
    }

    /** Whether the case ran but was not judged because its judge was unavailable (its own status, not a SKIP). */
    public function isJudgeUnavailable(): bool
    {
        return $this->reason === static::REASON_JUDGE_UNAVAILABLE;
    }

    /** Whether the case was skipped because its source drifted. */
    public function isSourceDrift(): bool
    {
        return $this->reason === static::REASON_SOURCE_DRIFTED;
    }

    /**
     * Whether the case was SKIPPED (its source drifted, write cases are not allowed here, the run's cost limit was
     * reached or the run was stopped before it), not merely not applicable.
     */
    public function isSkipped(): bool
    {
        return in_array($this->reason, [static::REASON_SOURCE_DRIFTED, static::REASON_WRITE_CASES_NOT_ALLOWED, static::REASON_BUDGET_REACHED, static::REASON_RUN_STOPPED], true);
    }

    /** The reason key. */
    public function getReason(): string
    {
        return $this->reason;
    }

    /** The sentence for the operator. */
    public function getDetail(): string
    {
        return $this->detail;
    }

    /** The requirement of the case the agent space cannot meet; empty for every other reason. */
    public function getRequirementName(): string
    {
        return $this->requirementName;
    }

    /**
     * @param string $requirementName
     * @return string the key of the reason of that requirement in an {@see AgentEvalNotApplicableReasons}
     */
    public static function uniqueKeyForRequirementName(string $requirementName): string
    {
        return self::class . '_' . $requirementName;
    }

    /**
     * The key of a reason of an unmet requirement is its requirement name; any other reason keeps the key of its own
     * object.
     */
    public function uniqueKey(): string
    {
        return $this->requirementName !== '' ? static::uniqueKeyForRequirementName($this->requirementName) : parent::uniqueKey();
    }

    /**
     * The reason in the form the case rows and the callers of the applicability check have always stored and printed
     * (the requirement name is not part of it).
     *
     * @return array{reason: string, detail: string}
     */
    public function toArray(): array
    {
        return ['reason' => $this->reason, 'detail' => $this->detail];
    }
}
