<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval\Runs;

use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTasks;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimate;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunStartRefusedException;
use DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService;
use RuntimeException;

/**
 * The estimate without a database and without fixtures: the plan, the history of the cases, the means per model and
 * flavor, the summed run costs and the range are scripted; a read can be made to fail.
 */
class AgentEvalRunEstimateServiceWithHistoryDouble extends AgentEvalRunEstimateService
{
    /** @var AgentEvalSuiteTasks|null The planned tasks */
    public ?AgentEvalSuiteTasks $plannedTasks = null;

    /** @var AgentEvalRunStartRefusedException|null A refusal the plan throws */
    public ?AgentEvalRunStartRefusedException $planRefusal = null;

    /** @var array<string, float> `<case>|<model>|<flavor>` => measured unit */
    public array $caseCostHistory = [];

    /** @var array<string, float> `|<model>|<flavor>` => assumed unit */
    public array $modelFlavorMeanCosts = [];

    public ?AgentEvalRunCosts $summedRunCosts = null;

    public bool $historyReadFails = false;

    public bool $jobColumnsAvailable = true;

    public bool $usageLogEnabled = true;

    public ?float $rangeMinInUSD = null;

    public ?float $rangeMaxInUSD = null;

    /** Adds a planned task of a case on a model in a flavor (`write` access when `$writes`). */
    public function planTask(string $caseId, ?string $modelName, string $flavor, bool $writes = false): void
    {
        $agentEvalSuiteTask = AgentEvalSuiteTask::newInstance();
        $agentEvalSuiteTask->taskId = 'tools:' . $caseId . ':' . ($modelName ?? 'default') . ':' . $flavor;
        $agentEvalSuiteTask->suite = 'tools';
        $agentEvalSuiteTask->caseId = $caseId;
        $agentEvalSuiteTask->modelName = $modelName;
        $agentEvalSuiteTask->flavor = $flavor;
        $agentEvalSuiteTask->access = $writes ? AgentEvalSuiteTask::ACCESS_WRITE : AgentEvalSuiteTask::ACCESS_READ;
        $agentEvalSuiteTask->resourceKey = $caseId;
        $agentEvalSuiteTask->agentSpaceId = 7;
        $agentEvalSuiteTask->estimatedSeconds = 60.0;
        $this->plannedTasks ??= AgentEvalSuiteTasks::newInstance();
        $this->plannedTasks->add($agentEvalSuiteTask);
    }

    public function planTasksOfSelection(AgentEvalRunSelection $agentEvalRunSelection): AgentEvalSuiteTasks
    {
        if ($this->planRefusal !== null) {
            throw $this->planRefusal;
        }
        return ($this->plannedTasks ?? AgentEvalSuiteTasks::newInstance())->buildCopy();
    }

    protected function findCaseCostHistory(array $caseIds): array
    {
        if ($this->historyReadFails) {
            throw new RuntimeException("Table 'AgentEvalSuiteCases' doesn't exist");
        }
        return $this->caseCostHistory;
    }

    protected function findModelFlavorMeanCosts(): array
    {
        return $this->modelFlavorMeanCosts;
    }

    protected function findSummedRunCosts(): ?AgentEvalRunCosts
    {
        return $this->summedRunCosts;
    }

    protected function applyRangeOfFormerRuns(AgentEvalRunEstimate $agentEvalRunEstimate): void
    {
        if ($this->rangeMaxInUSD === null) {
            return;
        }
        $agentEvalRunEstimate->rangeMinInUSD = $this->rangeMinInUSD;
        $agentEvalRunEstimate->rangeMaxInUSD = $this->rangeMaxInUSD;
        $agentEvalRunEstimate->rangeRunCount = 2;
    }

    protected function areJobColumnsAvailable(): bool
    {
        return $this->jobColumnsAvailable;
    }

    protected function isUsageLogEnabled(): bool
    {
        return $this->usageLogEnabled;
    }
}
