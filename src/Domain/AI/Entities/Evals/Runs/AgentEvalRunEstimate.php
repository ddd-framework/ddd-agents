<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * What a run of a selection will cost and take, before it starts ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService}):
 * the planned case runs, the cost by part ({@see $lines}), the range of the former totals of the same selection, the
 * wall time, the write cases and the ones skipped on this stage, the cost caps to pick from and why a run cannot start
 * here ({@see $blockers}). Stored on the started run (`costEstimate`) as the snapshot its projection compares with.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalRunEstimate extends ValueObject
{
    /** @var string The selection's signature ({@see AgentEvalRunSelection::buildSignature()}) */
    public string $selectionSignature = '';

    /** @var int The case runs the selection plans (the skipped ones included) */
    public int $plannedCaseRuns = 0;

    /** @var int Planned case runs that write (access write or exclusive) */
    public int $writingCaseRuns = 0;

    /** @var int Planned write case runs this stage refuses: stored as SKIPPED, never started, never charged */
    public int $skippedCaseRuns = 0;

    /** @var string|null Why this stage refuses write cases; null when it allows them */
    public ?string $writeCasesRefusalReason = null;

    /** @var float The estimated cost of the run in USD (the lines summed) */
    public float $costInUSD = 0.0;

    /** @var float|null The smallest total of a finished former run of the same selection in USD; null without one */
    public ?float $rangeMinInUSD = null;

    /** @var float|null The largest total of a finished former run of the same selection in USD; null without one */
    public ?float $rangeMaxInUSD = null;

    /** @var int The finished former runs of the same selection the range comes from */
    public int $rangeRunCount = 0;

    /** @var int The estimated wall time of the run in seconds (the schedule's plan) */
    public int $estimatedSeconds = 0;

    /** @var int The case processes the run starts at the same time */
    public int $maxProcesses = 0;

    /** @var AgentEvalRunEstimateLines The cost by part (and agent model) */
    public AgentEvalRunEstimateLines $lines;

    /** @var AgentEvalRunCapPresets The cost caps to pick from (the estimate plus 10, 25, 50 % by default) */
    public AgentEvalRunCapPresets $capPresets;

    /** @var AgentEvalRunEstimateBlockers Why a run cannot start here; empty when it can */
    public AgentEvalRunEstimateBlockers $blockers;

    /** @var bool Whether the stored history could be read; false = every unit is the default and the cap must cover it */
    public bool $isHistoryReadable = true;

    /** @var float The unit of a case run without history in USD (`AI.evalSuite.unmeasuredCaseCostInUSD`) */
    public float $defaultCaseRunCostInUSD = 0.0;

    /**
     * @var float|null The highest cap an admin start accepts on this stage, in USD; null = no maximum. The cap presets
     * stay at or below it.
     */
    public ?float $maxCapInUSD = null;

    /** @var string|null The stage this estimate was made on (`APP_STAGE`) */
    public ?string $stage = null;

    /** @var DateTime|null When the estimate was made (UTC) */
    public ?DateTime $estimatedAt = null;

    public function __construct()
    {
        parent::__construct();
        $this->lines = AgentEvalRunEstimateLines::newInstance();
        $this->capPresets = AgentEvalRunCapPresets::newInstance();
        $this->blockers = AgentEvalRunEstimateBlockers::newInstance();
    }

    /** Whether nothing blocks a run here. */
    public function isStartable(): bool
    {
        return $this->blockers->count() === 0;
    }

    /** The case runs that start (planned minus skipped). */
    public function countStartedCaseRuns(): int
    {
        return max(0, $this->plannedCaseRuns - $this->skippedCaseRuns);
    }

    /** The amount a cap must at least cover: the estimate, or the top of the range when that is higher. */
    public function getCostToCoverInUSD(): float
    {
        return max($this->costInUSD, $this->rangeMaxInUSD ?? 0.0);
    }

    /**
     * Whether `$confirmedCostInUSD` (what the operator saw) is within `$tolerancePercent` of this estimate. An estimate
     * of 0 confirms only 0.
     */
    public function isConfirmedBy(float $confirmedCostInUSD, float $tolerancePercent): bool
    {
        if ($this->costInUSD <= 0.0) {
            return abs($confirmedCostInUSD) < 0.005;
        }
        return abs($confirmedCostInUSD - $this->costInUSD) <= $this->costInUSD * max(0.0, $tolerancePercent) / 100;
    }
}
