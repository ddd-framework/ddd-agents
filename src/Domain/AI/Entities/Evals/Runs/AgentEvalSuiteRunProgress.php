<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * Where a running evaluation run stands, written on its row every few seconds by the suite command (`progress`, with
 * the heartbeat): the counts per outcome so far, what runs and waits, the cost so far (measured and charged, by part)
 * and the projection of the whole run from the estimate snapshot. The queued and running case runs let the reaper
 * write the rows of a run whose process was lost (NOT_RUN for the queued, ERROR for the running ones).
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalSuiteRunProgress extends ValueObject
{
    /** @var DateTime|null When the progress was taken (UTC) */
    public ?DateTime $takenAt = null;

    /** @var string|null What the run does now: PLANNING, RUNNING, STOPPING, RECORDING */
    public ?string $phase = null;

    /** @var int The case runs the run planned */
    public int $casesPlanned = 0;

    /** @var int Case runs that ended with a verdict (passed, failed, error, not applicable, without a verdict); not run and skipped are counted apart */
    public int $casesFinished = 0;

    /** @var int Case runs that passed */
    public int $casesPassed = 0;

    /** @var int Case runs that failed */
    public int $casesFailed = 0;

    /** @var int Case runs that ended in an error */
    public int $casesErrored = 0;

    /** @var int Case runs that did not apply to their space */
    public int $casesNotApplicable = 0;

    /** @var int Case runs not run (the cost cap, a stop) */
    public int $casesNotRun = 0;

    /** @var int Write case runs skipped on this stage */
    public int $casesSkipped = 0;

    /** @var int Case runs the judge gave no verdict for */
    public int $casesWithoutVerdict = 0;

    /** @var int Case runs waiting to start */
    public int $casesQueued = 0;

    /** @var int Case runs running now */
    public int $casesRunning = 0;

    /** @var AgentEvalRunSelectedCaseRuns The case runs running now */
    public AgentEvalRunSelectedCaseRuns $runningCaseRuns;

    /** @var AgentEvalRunSelectedCaseRuns The case runs waiting to start */
    public AgentEvalRunSelectedCaseRuns $queuedCaseRuns;

    /** @var float What the run cost so far in USD: measured plus charged (the amount the cap is checked against) */
    public float $costSoFarInUSD = 0.0;

    /** @var float Of it, charged for case runs that ended without a measured cost, in USD */
    public float $chargedCostInUSD = 0.0;

    /** @var AgentEvalRunCosts|null The cost so far by part */
    public ?AgentEvalRunCosts $runCosts = null;

    /**
     * @var float|null The projected cost of the whole run in USD: the cost so far plus the estimate's unit of every
     * case run not yet finished (the estimate snapshot); null without an estimate
     */
    public ?float $projectedCostInUSD = null;

    /** @var float|null The run's cap in USD; null = none */
    public ?float $maxCostInUSD = null;

    public function __construct()
    {
        parent::__construct();
        $this->runningCaseRuns = AgentEvalRunSelectedCaseRuns::newInstance();
        $this->queuedCaseRuns = AgentEvalRunSelectedCaseRuns::newInstance();
    }
}
