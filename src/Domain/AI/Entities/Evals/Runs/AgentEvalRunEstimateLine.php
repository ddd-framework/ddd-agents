<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One line of a run's cost estimate: what one part of the run costs (the agent on one model, the judge, the simulated
 * owner, the decision model, the advisor, everything else), as case runs × unit, and where the units come from.
 *
 * Unit sources: MEASURED — the mean of the newest stored cases of the same case, model and flavor; ASSUMED — no such
 * case, the mean of the model's stored cases in the flavor; DEFAULT — neither, the setting
 * `AI.evalSuite.unmeasuredCaseCostInUSD` (the agent) or the package's fallback (the judge); MIXED — the line's case
 * runs come from several sources (the counts per source say how many).
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalRunEstimateLine extends ValueObject
{
    public const string PART_AGENT = 'AGENT';
    public const string PART_JUDGE = 'JUDGE';
    public const string PART_SIMULATED_OWNER = 'SIMULATED_OWNER';
    public const string PART_DECISION_MODEL = 'DECISION_MODEL';
    public const string PART_ADVISOR = 'ADVISOR';
    public const string PART_OTHER = 'OTHER';

    public const string UNIT_SOURCE_MEASURED = 'MEASURED';
    public const string UNIT_SOURCE_ASSUMED = 'ASSUMED';
    public const string UNIT_SOURCE_DEFAULT = 'DEFAULT';
    public const string UNIT_SOURCE_MIXED = 'MIXED';

    /** @var string The part: AGENT, JUDGE, SIMULATED_OWNER, DECISION_MODEL, ADVISOR or OTHER */
    public string $part = self::PART_AGENT;

    /** @var string|null The agent model of an AGENT line; null for the default model and for every other part */
    public ?string $modelName = null;

    /** @var int The case runs the line covers */
    public int $caseRuns = 0;

    /** @var float The mean cost of one case run in USD (the line's cost / its case runs) */
    public float $unitCostInUSD = 0.0;

    /** @var float The line's cost in USD */
    public float $costInUSD = 0.0;

    /** @var string Where the units come from: MEASURED, ASSUMED, DEFAULT or MIXED */
    public string $unitSource = self::UNIT_SOURCE_DEFAULT;

    /** @var int Case runs priced by their own measured history */
    public int $measuredCaseRuns = 0;

    /** @var int Case runs priced by their model's mean in the flavor */
    public int $assumedCaseRuns = 0;

    /** @var int Case runs priced by the default unit */
    public int $defaultCaseRuns = 0;

    /** A line of one part (and model) without case runs yet. */
    public static function forPart(string $part, ?string $modelName = null): static
    {
        $agentEvalRunEstimateLine = new static();
        $agentEvalRunEstimateLine->part = $part;
        $agentEvalRunEstimateLine->modelName = $modelName;
        return $agentEvalRunEstimateLine;
    }

    /** Adds one case run of `$unitCostInUSD` from `$unitSource` (MEASURED, ASSUMED or DEFAULT). */
    public function addCaseRun(float $unitCostInUSD, string $unitSource): void
    {
        $this->caseRuns++;
        $this->costInUSD += max(0.0, $unitCostInUSD);
        match ($unitSource) {
            static::UNIT_SOURCE_MEASURED => $this->measuredCaseRuns++,
            static::UNIT_SOURCE_ASSUMED => $this->assumedCaseRuns++,
            default => $this->defaultCaseRuns++,
        };
        $this->refreshUnitAndSource();
    }

    /** Adds `$caseRuns` case runs of one unit and source at once. */
    public function addCaseRuns(int $caseRuns, float $unitCostInUSD, string $unitSource): void
    {
        for ($caseRunIndex = 0; $caseRunIndex < $caseRuns; $caseRunIndex++) {
            $this->addCaseRun($unitCostInUSD, $unitSource);
        }
    }

    /** Recomputes the unit (cost / case runs, rounded to 6 places) and the source of the counts. */
    protected function refreshUnitAndSource(): void
    {
        $this->costInUSD = round($this->costInUSD, 6);
        $this->unitCostInUSD = $this->caseRuns > 0 ? round($this->costInUSD / $this->caseRuns, 6) : 0.0;
        $sourcesWithCaseRuns = array_filter([
            static::UNIT_SOURCE_MEASURED => $this->measuredCaseRuns,
            static::UNIT_SOURCE_ASSUMED => $this->assumedCaseRuns,
            static::UNIT_SOURCE_DEFAULT => $this->defaultCaseRuns,
        ]);
        $this->unitSource = count($sourcesWithCaseRuns) === 1 ? (string)array_key_first($sourcesWithCaseRuns) : ($sourcesWithCaseRuns === [] ? static::UNIT_SOURCE_DEFAULT : static::UNIT_SOURCE_MIXED);
    }

    /** Content-keyed: one line per part and model. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->part . '|' . ($this->modelName ?? ''));
    }
}
