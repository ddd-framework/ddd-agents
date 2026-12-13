<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\UsageLogs\AIUsageBookedCosts;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What an evaluation run (or one of its cases) cost in USD, all of it, split by who made the calls: the agent under
 * evaluation (its own model steps), the decision model (`AI.AGENT.DECIDE.TURN`), the simulated owner
 * (`AI.AGENT.SIMULATE.OWNER`), the judge (`AI.AGENT.JUDGE.EVALUATION`) and everything else (the supervisor's
 * checkpoints, summaries, compaction, activity lines, …), plus what is charged for cases that ended without a measured
 * cost (a child killed at its ceiling, stopped or crashed: {@see $chargedCostUsd}). {@see getTotalCostUsd()} is the
 * run's whole cost.
 *
 * Measured per case by {@see \DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService} from the bookings that write the
 * AI usage log (ddd-ai's `AIUsageLog` rows) and stamped on the case row as `runCosts` ({@see toArray()}); a run sums its
 * rows ({@see fromCaseRows()}). A row without the block (written before 2.4.0, a selection or recall child) counts its
 * `costUsd` as the agent's and its `judgeCostUsd` / `driverCostUsd` as the judge's and the simulated owner's
 * ({@see fromCaseRow()}), and counts as a case measured without the usage log.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalRunCosts extends ValueObject
{
    /** @var string The key of the block on a case row and in a run summary's `metrics` */
    public const string ROW_KEY = 'runCosts';

    /** @var float The agent's own model steps (its message rows) in USD */
    public float $agentCostUsd = 0.0;

    /** @var float The decision model's calls (`AI.AGENT.DECIDE.TURN`) in USD */
    public float $decisionModelCostUsd = 0.0;

    /** @var float The advisor's consultations (`AI.AGENT.CONSULT.ADVISOR`, `consultAdvisor`) in USD */
    public float $advisorCostUsd = 0.0;

    /** @var float The simulated owner's calls (`AI.AGENT.SIMULATE.OWNER`) in USD */
    public float $simulatedOwnerCostUsd = 0.0;

    /** @var float The judge's calls (`AI.AGENT.JUDGE.EVALUATION`) in USD */
    public float $judgeCostUsd = 0.0;

    /**
     * @var float Every other cost of the run in USD: the supervisor's checkpoints (its own conversation's model steps),
     * summaries, compaction, activity lines and every other booked scope
     */
    public float $otherCostUsd = 0.0;

    /**
     * @var float What is charged, in USD, for the cases that ended without a measured cost (a child killed at its
     * ceiling, stopped or crashed: its spend is unknown), so that the cost limit still trips on runaway cases; an
     * estimate, not a measurement ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService::chargeCaseWithoutMeasuredCost()})
     */
    public float $chargedCostUsd = 0.0;

    /** @var int The cases charged instead of measured ({@see $chargedCostUsd}) */
    public int $chargedCases = 0;

    /** @var int The cases whose costs are in these figures */
    public int $measuredCases = 0;

    /** @var int Of {@see $measuredCases}: the cases with a judge cost (the base of the judge's mean per case) */
    public int $judgedCases = 0;

    /**
     * @var int Of {@see $measuredCases}: the cases measured without the AI usage log (switched off, or a row without
     * the block): their decision-model and other costs are not known, so the total is a lower bound
     */
    public int $casesWithoutUsageLog = 0;

    /** The run's whole cost: every part together. */
    public function getTotalCostUsd(): float
    {
        return $this->agentCostUsd + $this->decisionModelCostUsd + $this->advisorCostUsd + $this->simulatedOwnerCostUsd + $this->judgeCostUsd + $this->otherCostUsd
            + $this->chargedCostUsd;
    }

    /** Whether every case was measured, and from the usage log (the total is complete). */
    public function isComplete(): bool
    {
        return $this->casesWithoutUsageLog === 0 && !$this->hasChargedCost();
    }

    /** The mean measured cost of a measured case (charged cases left out); null when no case was measured. */
    public function findMeanCostPerMeasuredCaseUsd(): ?float
    {
        return $this->measuredCases > 0 ? ($this->getTotalCostUsd() - $this->chargedCostUsd) / $this->measuredCases : null;
    }

    /**
     * Adds one booked amount under its usage scope: the decision model's, the simulated owner's and the judge's scope
     * to their part, the agent's own chat scope to the agent, every other scope to "other".
     */
    public function addCostOfUsageScope(string $usageScope, float $costUsd): void
    {
        match ($usageScope) {
            AgentAIUsageScope::AI_AGENT_DECIDE_TURN => $this->decisionModelCostUsd += $costUsd,
            AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR => $this->advisorCostUsd += $costUsd,
            AgentAIUsageScope::AI_AGENT_SIMULATE_OWNER => $this->simulatedOwnerCostUsd += $costUsd,
            AgentAIUsageScope::AI_AGENT_JUDGE_EVALUATION => $this->judgeCostUsd += $costUsd,
            AgentAIUsageScope::AI_CONVERSATION_SEND_MESSAGE => $this->agentCostUsd += $costUsd,
            default => $this->otherCostUsd += $costUsd,
        };
    }

    /**
     * Moves what the agent's tool calls booked under a usage scope of its own part out of the agent's cost: the advisor's
     * consultations (`AI.AGENT.CONSULT.ADVISOR`) are booked on the `consultAdvisor` call
     * (`ToolCall::$executionCosts`), so the row's `costUsd` holds them; they are counted as the advisor's. The agent's
     * part never goes below 0.
     */
    public function moveToolCallCostsOfOwnPartsOutOfAgentCost(AIUsageBookedCosts $toolCallBookedCosts): void
    {
        foreach ($toolCallBookedCosts->scopeBookedCosts->getElements() as $aIUsageScopeBookedCost) {
            if ($aIUsageScopeBookedCost->usageScope !== AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR || $aIUsageScopeBookedCost->costInUSD <= 0.0) {
                continue;
            }
            $this->advisorCostUsd += $aIUsageScopeBookedCost->costInUSD;
            $this->agentCostUsd = max(0.0, $this->agentCostUsd - $aIUsageScopeBookedCost->costInUSD);
        }
    }

    /** Adds the figures of another run or case to these. */
    public function addRunCosts(AgentEvalRunCosts $otherRunCosts): void
    {
        $this->agentCostUsd += $otherRunCosts->agentCostUsd;
        $this->decisionModelCostUsd += $otherRunCosts->decisionModelCostUsd;
        $this->advisorCostUsd += $otherRunCosts->advisorCostUsd;
        $this->simulatedOwnerCostUsd += $otherRunCosts->simulatedOwnerCostUsd;
        $this->judgeCostUsd += $otherRunCosts->judgeCostUsd;
        $this->otherCostUsd += $otherRunCosts->otherCostUsd;
        $this->chargedCostUsd += $otherRunCosts->chargedCostUsd;
        $this->chargedCases += $otherRunCosts->chargedCases;
        $this->measuredCases += $otherRunCosts->measuredCases;
        $this->judgedCases += $otherRunCosts->judgedCases;
        $this->casesWithoutUsageLog += $otherRunCosts->casesWithoutUsageLog;
    }

    /**
     * The costs of one case row: its `runCosts` block, else (a row without it) its `costUsd` as the agent's and its
     * `judgeCostUsd` / `driverCostUsd` as the judge's and the simulated owner's, counted as measured without the usage
     * log. A second attempt carries its first attempt's block (`firstAttempt.runCosts`), which is added: both ran.
     */
    public static function fromCaseRow(AgentEvalCaseRow $agentEvalCaseRow): static
    {
        $agentEvalRunCosts = static::fromRowFields($agentEvalCaseRow->toArray());
        $firstAttempt = $agentEvalCaseRow->getValue('firstAttempt');
        if (is_array($firstAttempt) && is_array($firstAttempt[static::ROW_KEY] ?? null)) {
            $firstAttemptRunCosts = static::fromArray($firstAttempt[static::ROW_KEY]);
            $firstAttemptRunCosts->measuredCases = 0;
            $firstAttemptRunCosts->judgedCases = 0;
            $firstAttemptRunCosts->chargedCases = 0;
            $agentEvalRunCosts->addRunCosts($firstAttemptRunCosts);
        }
        return $agentEvalRunCosts;
    }

    /**
     * The costs of a decoded case row (see {@see fromCaseRow()}, without the first attempt).
     *
     * @param array<string, mixed> $rowFields
     * @return static
     */
    public static function fromRowFields(array $rowFields): static
    {
        if (is_array($rowFields[static::ROW_KEY] ?? null)) {
            return static::fromArray($rowFields[static::ROW_KEY]);
        }
        $agentEvalRunCosts = static::newInstance();
        $agentEvalRunCosts->agentCostUsd = (float)($rowFields['costUsd'] ?? 0.0);
        $agentEvalRunCosts->judgeCostUsd = (float)($rowFields['judgeCostUsd'] ?? 0.0);
        $agentEvalRunCosts->simulatedOwnerCostUsd = (float)($rowFields['driverCostUsd'] ?? 0.0);
        $agentEvalRunCosts->measuredCases = 1;
        $agentEvalRunCosts->judgedCases = $agentEvalRunCosts->judgeCostUsd > 0.0 ? 1 : 0;
        $agentEvalRunCosts->casesWithoutUsageLog = 1;
        return $agentEvalRunCosts;
    }

    /**
     * The sum of the costs of every row ({@see fromCaseRow()}). A row of a case the agent never ran (not run for the
     * budget, not applicable) counts only when it carries a measured block: its preparation may have booked something.
     */
    public static function fromCaseRows(AgentEvalCaseRows $agentEvalCaseRows): static
    {
        $agentEvalRunCosts = static::newInstance();
        foreach ($agentEvalCaseRows->getElements() as $agentEvalCaseRow) {
            if ($agentEvalCaseRow->isNotApplicable() && !$agentEvalCaseRow->isJudgeUnavailable() && !is_array($agentEvalCaseRow->getValue(static::ROW_KEY))) {
                continue;
            }
            $caseRunCosts = static::fromCaseRow($agentEvalCaseRow);
            $agentEvalRunCosts->addRunCosts($caseRunCosts);
        }
        return $agentEvalRunCosts;
    }

    /**
     * The figures of a stored block ({@see toArray()}); a missing key counts 0.
     *
     * @param array<string, mixed> $storedFields
     * @return static
     */
    public static function fromArray(array $storedFields): static
    {
        $agentEvalRunCosts = static::newInstance();
        $agentEvalRunCosts->agentCostUsd = (float)($storedFields['agentCostUsd'] ?? 0.0);
        $agentEvalRunCosts->decisionModelCostUsd = (float)($storedFields['decisionModelCostUsd'] ?? 0.0);
        $agentEvalRunCosts->advisorCostUsd = (float)($storedFields['advisorCostUsd'] ?? 0.0);
        $agentEvalRunCosts->simulatedOwnerCostUsd = (float)($storedFields['simulatedOwnerCostUsd'] ?? 0.0);
        $agentEvalRunCosts->judgeCostUsd = (float)($storedFields['judgeCostUsd'] ?? 0.0);
        $agentEvalRunCosts->otherCostUsd = (float)($storedFields['otherCostUsd'] ?? 0.0);
        $agentEvalRunCosts->chargedCostUsd = (float)($storedFields['chargedCostUsd'] ?? 0.0);
        $agentEvalRunCosts->chargedCases = (int)($storedFields['chargedCases'] ?? 0);
        $agentEvalRunCosts->measuredCases = (int)($storedFields['measuredCases'] ?? 0);
        $agentEvalRunCosts->judgedCases = (int)($storedFields['judgedCases'] ?? 0);
        $agentEvalRunCosts->casesWithoutUsageLog = (int)($storedFields['casesWithoutUsageLog'] ?? 0);
        return $agentEvalRunCosts;
    }

    /**
     * The stored block: every part (the advisor's only when above 0), the total, the counts; six decimals.
     *
     * @return array<string, float|int>
     */
    public function toArray(): array
    {
        $storedFields = [
            'totalCostUsd' => round($this->getTotalCostUsd(), 6),
            'agentCostUsd' => round($this->agentCostUsd, 6),
            'decisionModelCostUsd' => round($this->decisionModelCostUsd, 6),
            'simulatedOwnerCostUsd' => round($this->simulatedOwnerCostUsd, 6),
            'judgeCostUsd' => round($this->judgeCostUsd, 6),
            'otherCostUsd' => round($this->otherCostUsd, 6),
            'chargedCostUsd' => round($this->chargedCostUsd, 6),
            'chargedCases' => $this->chargedCases,
            'measuredCases' => $this->measuredCases,
            'judgedCases' => $this->judgedCases,
            'casesWithoutUsageLog' => $this->casesWithoutUsageLog,
        ];
        // the advisor's part only when it booked something: the stored block of a run without it stays as it was
        if ($this->advisorCostUsd > 0.0) {
            $storedFields['advisorCostUsd'] = round($this->advisorCostUsd, 6);
        }
        return $storedFields;
    }

    /**
     * The printed line: the TOTAL first, then the parts, the charged part only when a case was charged; a note for each
     * reason the total is not exact (cases measured without the usage log: a lower bound; charged cases: estimated).
     */
    /**
     * Whether part of the total is charged, not measured ({@see $chargedCostUsd}): a retried case's charged first
     * attempt counts no case, but its charge.
     */
    public function hasChargedCost(): bool
    {
        return $this->chargedCostUsd > 0.0;
    }

    /** The measured part of the total: {@see getTotalCostUsd()} without the charge. */
    public function getMeasuredCostUsd(): float
    {
        return $this->getTotalCostUsd() - $this->chargedCostUsd;
    }

    public function buildTotalCostLine(): string
    {
        $notes = [];
        if ($this->casesWithoutUsageLog > 0) {
            $notes[] = sprintf('at least: %d case(s) measured without the AI usage log, their decision-model and other costs are missing', $this->casesWithoutUsageLog);
        }
        if ($this->hasChargedCost()) {
            $notes[] = $this->chargedCases > 0
                ? sprintf('estimated: %d case(s) ended without a result (killed at the ceiling, stopped or crashed), their unknown cost charged as $%.4f', $this->chargedCases, $this->chargedCostUsd)
                : sprintf('estimated: a first attempt ended without a result (killed at the ceiling, stopped or crashed), its unknown cost charged as $%.4f', $this->chargedCostUsd);
        }
        return sprintf(
            'TOTAL cost of the run: $%.4f = agent $%.4f + decision model $%.4f%s + simulated owner $%.4f + judge $%.4f + other $%.4f%s%s',
            $this->getTotalCostUsd(),
            $this->agentCostUsd,
            $this->decisionModelCostUsd,
            $this->advisorCostUsd > 0.0 ? sprintf(' + advisor $%.4f', $this->advisorCostUsd) : '',
            $this->simulatedOwnerCostUsd,
            $this->judgeCostUsd,
            $this->otherCostUsd,
            $this->hasChargedCost() ? sprintf(' + charged $%.4f', $this->chargedCostUsd) : '',
            $notes === [] ? '' : ' (' . implode('; ', $notes) . ')'
        );
    }
}
