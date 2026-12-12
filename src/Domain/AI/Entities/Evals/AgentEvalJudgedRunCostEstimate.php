<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The estimate a judged run prints before it starts
 * ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService::estimateJudgedRunCost()}): the judged cases × the
 * judge's mean cost per judged case of the newest stored runs, or × the fallback
 * ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService::FALLBACK_JUDGE_COST_PER_CASE_IN_USD}) without such a
 * run. The judge's part only: the agent, the simulated owner and the decision model come on top.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalJudgedRunCostEstimate extends ValueObject
{
    /** @var int The judged cases the run plans */
    public int $judgedCaseCount = 0;

    /** @var float The judge's cost per judged case in USD the estimate uses */
    public float $judgeCostPerCaseUsd = 0.0;

    /** @var int The judged cases of the stored runs the mean comes from; 0 = the fallback */
    public int $historyJudgedCases = 0;

    /** @var float|null The cost limit of the run in USD; null = none */
    public ?float $maxCostInUSD = null;

    /** The estimated judge cost of the run in USD. */
    public function getEstimatedJudgeCostUsd(): float
    {
        return $this->judgedCaseCount * $this->judgeCostPerCaseUsd;
    }

    /** Whether the mean comes from stored runs (not the fallback). */
    public function isFromHistory(): bool
    {
        return $this->historyJudgedCases > 0;
    }

    /** The printed line: the estimate, where its mean comes from, and the run's limit. */
    public function buildEstimateLine(): string
    {
        return sprintf(
            'Estimated judge cost: ~$%.2f = %d judged case(s) × $%.4f/case (%s) — agent, simulated owner and decision model come on top; %s',
            $this->getEstimatedJudgeCostUsd(),
            $this->judgedCaseCount,
            $this->judgeCostPerCaseUsd,
            $this->isFromHistory()
                ? sprintf('mean of %d judged case(s) of the newest stored runs', $this->historyJudgedCases)
                : 'fallback: no stored run measured the judge',
            $this->maxCostInUSD !== null ? sprintf('the run stops at %.2f USD (--max-cost)', $this->maxCostInUSD) : 'no cost limit'
        );
    }
}
