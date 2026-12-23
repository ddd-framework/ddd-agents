<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Quality;

use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\AgentEvalStoredRunOptions;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One recorded evaluation run as a quality view lists it: what ran, when, and how its cases ended.
 *
 * A case counts towards the judged cases when it could pass or fail: every case but the ones that did not apply to
 * their space, the ones marked as failing by design, the ones not run and the skipped ones (a case without the judge's
 * verdict counts, not passed). The run is green when it ended FINISHED (a row without status counts as FINISHED), has
 * judged cases and none of them failed, broke or went without a verdict: a green run has a pass rate of 1. A stopped,
 * aborted or still active run is never green.
 *
 * Since 3.19.0 it carries the run's live state (`status`, `endReason`, `origin`, `startedByAccountId`), its cap and
 * estimate and its cost by part; a row written before the job columns reads `status` FINISHED.
 *
 * @phpstan-consistent-constructor
 */
class AgentQualityEvalRunSummary extends ValueObject
{
    /** @var int The id of the recorded run */
    public ?int $evalRunId = null;

    /** @var string|null What the run covered (its label, skill or purpose) */
    public ?string $suiteLabel = null;

    /** @var string|null The console command that ran */
    public ?string $command = null;

    /** @var string|null The host the run ran on (its traces are files there) */
    public ?string $host = null;

    /** @var DateTime|null When the run started */
    public ?DateTime $startedAt = null;

    /** @var DateTime|null When the run ended */
    public ?DateTime $finishedAt = null;

    /** @var int|null The seconds between start and end; null when one of them is missing */
    public ?int $durationSeconds = null;

    /** @var int Cases recorded, every verdict */
    public int $casesTotal = 0;

    /** @var int Cases that could pass or fail */
    public int $casesJudged = 0;

    /** @var int Cases that passed */
    public int $casesPassed = 0;

    /** @var int Cases that failed */
    public int $casesFailed = 0;

    /** @var int Cases that did not finish (an exception, a timeout, no result) */
    public int $casesErrored = 0;

    /** @var int Cases that did not apply to their space */
    public int $casesNotApplicable = 0;

    /** @var int Cases marked as failing by design */
    public int $casesFailedAsExpected = 0;

    /** @var float|null The share of the judged cases that passed, 0–1; null without a judged case */
    public ?float $passRate = null;

    /** @var bool True when the run ended FINISHED, has judged cases and none failed, broke or went without a verdict */
    public bool $isGreen = false;

    /** @var string|null The run's options as a small JSON object (models, flavors, suites) */
    public ?string $runOptionsJson = null;

    /**
     * @var string|null The model the cases ran with; several models are joined by a comma. From the cases of the run,
     * else from the run's options (`model`, `models`); null when neither names one (a run with the conversation
     * default and no recorded case model).
     */
    public ?string $modelName = null;

    /** @var string[] The models of {@see self::$modelName}, one per entry */
    public array $modelNames = [];

    /**
     * @var float|null What the cases of the run recorded as their cost, in USD, summed; null when no case recorded
     * a cost. It is the cost of the agent's conversations of the cases; the calls of a judge or a simulated owner are
     * in it only where the case recorded them.
     */
    public ?float $costInUSD = null;

    /** @var string|null The folder of the full traces in the results folder of the host */
    public ?string $logDirectoryName = null;

    /** @var string PREPARING, RUNNING, STOPPING, STOPPED, ABORTED or FINISHED (a row without status) */
    public string $status = 'FINISHED';

    /** @var string|null Why the run ended (COMPLETED, CAP_REACHED, STOPPED_BY_USER, MAX_DURATION, START_CANCELLED, START_FAILED, PROCESS_LOST, SLOT_RELEASED) */
    public ?string $endReason = null;

    /** @var string|null Where the run was started: ADMIN or CONSOLE */
    public ?string $origin = null;

    /** @var int|null The account that started it */
    public ?int $startedByAccountId = null;

    /** @var float|null The run's cost cap in USD */
    public ?float $maxCostInUSD = null;

    /** @var float|null The estimate it started with, in USD */
    public ?float $estimatedCostInUSD = null;

    /** @var float|null The run's whole cost in USD (agent, decision model, simulated owner, judge, other, charged) */
    public ?float $totalCostInUSD = null;

    /** @var AgentEvalRunCosts|null The run's cost by part */
    public ?AgentEvalRunCosts $runCosts = null;

    /** @var int Cases not run (the cost cap or a stop came first) */
    public int $casesNotRun = 0;

    /** @var int Write cases skipped on the run's stage */
    public int $casesSkipped = 0;

    /** @var int Cases the judge gave no verdict for (counted, not passed) */
    public int $casesWithoutVerdict = 0;

    /** @var int|null The run it follows */
    public ?int $followUpOfEvalRunId = null;

    /**
     * The summary of a recorded run.
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun
     * @return static
     */
    public static function fromSuiteRun(AgentEvalSuiteRun $agentEvalSuiteRun): static
    {
        $agentQualityEvalRunSummary = new static();
        $agentQualityEvalRunSummary->evalRunId = $agentEvalSuiteRun->id ?? null;
        $agentQualityEvalRunSummary->suiteLabel = $agentEvalSuiteRun->suiteLabel ?? null;
        $agentQualityEvalRunSummary->command = $agentEvalSuiteRun->command ?? null;
        $agentQualityEvalRunSummary->host = $agentEvalSuiteRun->host ?? null;
        $agentQualityEvalRunSummary->startedAt = $agentEvalSuiteRun->startedAt ?? null;
        $agentQualityEvalRunSummary->finishedAt = $agentEvalSuiteRun->finishedAt ?? null;
        if ($agentQualityEvalRunSummary->startedAt !== null && $agentQualityEvalRunSummary->finishedAt !== null) {
            $agentQualityEvalRunSummary->durationSeconds = max(0, $agentQualityEvalRunSummary->finishedAt->getTimestamp() - $agentQualityEvalRunSummary->startedAt->getTimestamp());
        }
        $agentQualityEvalRunSummary->casesTotal = $agentEvalSuiteRun->casesTotal;
        $agentQualityEvalRunSummary->casesPassed = $agentEvalSuiteRun->casesPassed;
        $agentQualityEvalRunSummary->casesFailed = $agentEvalSuiteRun->casesFailed;
        $agentQualityEvalRunSummary->casesErrored = $agentEvalSuiteRun->casesErrored;
        $agentQualityEvalRunSummary->casesNotApplicable = $agentEvalSuiteRun->casesNotApplicable;
        $agentQualityEvalRunSummary->casesFailedAsExpected = $agentEvalSuiteRun->casesFailedAsExpected;
        $agentQualityEvalRunSummary->casesNotRun = $agentEvalSuiteRun->casesNotRun;
        $agentQualityEvalRunSummary->casesSkipped = $agentEvalSuiteRun->casesSkipped;
        $agentQualityEvalRunSummary->casesWithoutVerdict = $agentEvalSuiteRun->casesWithoutVerdict;
        $agentQualityEvalRunSummary->casesJudged = max(
            0,
            $agentEvalSuiteRun->casesTotal - $agentEvalSuiteRun->casesNotApplicable - $agentEvalSuiteRun->casesFailedAsExpected
            - $agentEvalSuiteRun->casesNotRun - $agentEvalSuiteRun->casesSkipped
        );
        $agentQualityEvalRunSummary->status = $agentEvalSuiteRun->getEffectiveStatus();
        $agentQualityEvalRunSummary->endReason = $agentEvalSuiteRun->endReason;
        $agentQualityEvalRunSummary->origin = $agentEvalSuiteRun->origin;
        $agentQualityEvalRunSummary->startedByAccountId = $agentEvalSuiteRun->startedByAccountId;
        $agentQualityEvalRunSummary->maxCostInUSD = $agentEvalSuiteRun->maxCostInUSD;
        $agentQualityEvalRunSummary->estimatedCostInUSD = $agentEvalSuiteRun->estimatedCostInUSD;
        $agentQualityEvalRunSummary->totalCostInUSD = $agentEvalSuiteRun->totalCostInUSD ?? null;
        $agentQualityEvalRunSummary->runCosts = $agentEvalSuiteRun->runCosts ?? null;
        $agentQualityEvalRunSummary->followUpOfEvalRunId = $agentEvalSuiteRun->followUpOfAgentEvalSuiteRunId;
        $agentQualityEvalRunSummary->passRate = $agentQualityEvalRunSummary->casesJudged > 0
            ? round(min($agentEvalSuiteRun->casesPassed, $agentQualityEvalRunSummary->casesJudged) / $agentQualityEvalRunSummary->casesJudged, 4)
            : null;
        $agentQualityEvalRunSummary->isGreen = static::isSuiteRunGreen($agentEvalSuiteRun, $agentQualityEvalRunSummary->casesJudged);
        $agentQualityEvalRunSummary->runOptionsJson = $agentEvalSuiteRun->runOptionsJson ?? null;
        $agentQualityEvalRunSummary->logDirectoryName = $agentEvalSuiteRun->logDirectoryName ?? null;
        $agentQualityEvalRunSummary->applyModelNames(static::readModelNamesOfRunOptions($agentEvalSuiteRun->getRunOptions()));
        return $agentQualityEvalRunSummary;
    }

    /**
     * Whether a recorded run is green: it ended FINISHED (a row without status reads FINISHED), it has judged cases,
     * and none of them failed, broke or went without the judge's verdict. Pure.
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun
     * @param int $casesJudged
     * @return bool
     */
    public static function isSuiteRunGreen(AgentEvalSuiteRun $agentEvalSuiteRun, int $casesJudged): bool
    {
        return $agentEvalSuiteRun->getEffectiveStatus() === AgentEvalSuiteRun::STATUS_FINISHED
            && $casesJudged > 0
            && $agentEvalSuiteRun->casesFailed === 0
            && $agentEvalSuiteRun->casesErrored === 0
            && $agentEvalSuiteRun->casesWithoutVerdict === 0;
    }

    /**
     * The models a run's options name: `model` of a run of one model, `models` of a suite run. Pure.
     *
     * @param AgentEvalStoredRunOptions $agentEvalStoredRunOptions
     * @return string[]
     */
    public static function readModelNamesOfRunOptions(AgentEvalStoredRunOptions $agentEvalStoredRunOptions): array
    {
        $modelNames = [];
        $modelNameOfSingleModelRun = $agentEvalStoredRunOptions->getModelName();
        if ($modelNameOfSingleModelRun !== null) {
            $modelNames[] = $modelNameOfSingleModelRun;
        }
        $modelNamesOfSuiteRun = $agentEvalStoredRunOptions->getValue('models');
        foreach (is_array($modelNamesOfSuiteRun) ? $modelNamesOfSuiteRun : [] as $modelNameOfSuiteRun) {
            if (is_string($modelNameOfSuiteRun)) {
                $modelNames[] = $modelNameOfSuiteRun;
            }
        }
        return $modelNames;
    }

    /**
     * Sets what the cases of the run sum to: their models (they replace the ones of the run's options, which a run
     * with the conversation default does not name) and their cost.
     *
     * @param array<string, float|null> $costInUSDByModelName model name ('' for cases without one) => summed cost,
     *                                                        null when no case of that model recorded one
     * @return void
     */
    public function applyCostInUSDByModelNameOfCases(array $costInUSDByModelName): void
    {
        $modelNamesOfCases = [];
        $costInUSD = null;
        foreach ($costInUSDByModelName as $modelName => $costInUSDOfModel) {
            if (trim((string)$modelName) !== '') {
                $modelNamesOfCases[] = (string)$modelName;
            }
            if ($costInUSDOfModel !== null) {
                $costInUSD = ($costInUSD ?? 0.0) + $costInUSDOfModel;
            }
        }
        if ($modelNamesOfCases !== []) {
            $this->applyModelNames($modelNamesOfCases);
        }
        $this->costInUSD = $costInUSD !== null ? round($costInUSD, 4) : null;
    }

    /**
     * @param string[] $modelNames
     * @return void
     */
    protected function applyModelNames(array $modelNames): void
    {
        $this->modelNames = array_values(array_unique(array_filter(array_map('trim', $modelNames))));
        $this->modelName = $this->modelNames === [] ? null : implode(', ', $this->modelNames);
    }
}
