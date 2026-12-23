<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval\Runs;

use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunsService;

/**
 * The jobs service without a database, a broker or a child process: the schema, the usage log, the estimate, the run
 * record, the slot holder, the dispatch, the claim and the compare-and-set end are scripted or recorded.
 */
class AgentEvalSuiteRunJobsServiceWithoutDatabaseDouble extends AgentEvalSuiteRunJobsService
{
    public bool $jobColumnsAvailable = true;

    public bool $usageLogEnabled = true;

    public bool $runningInCli = true;

    public bool $claimSucceeds = true;

    public ?AgentEvalRunEstimateServiceWithHistoryDouble $estimateServiceDouble = null;

    public ?AgentEvalSuiteRunsServiceOpeningDouble $suiteRunsServiceDouble = null;

    /** @var AgentEvalSuiteRun|null The run that holds the slot */
    public ?AgentEvalSuiteRun $runHoldingSlot = null;

    /** @var int[] The runs whose message was dispatched */
    public array $dispatchedRunIds = [];

    /** @var string[] `<run id>:<end reason>:<state>` of every compare-and-set end */
    public array $abortedRuns = [];

    /** @var int[] The runs claimed */
    public array $claimedRunIds = [];

    /** @var int[] The runs whose child process was started */
    public array $childProcessRunIds = [];

    public function areJobColumnsAvailable(): bool
    {
        return $this->jobColumnsAvailable;
    }

    protected function isUsageLogEnabled(): bool
    {
        return $this->usageLogEnabled;
    }

    protected function getEstimateService(): AgentEvalRunEstimateService
    {
        $this->estimateServiceDouble ??= new AgentEvalRunEstimateServiceWithHistoryDouble();
        return $this->estimateServiceDouble;
    }

    protected function getSuiteRunsService(): AgentEvalSuiteRunsService
    {
        $this->suiteRunsServiceDouble ??= new AgentEvalSuiteRunsServiceOpeningDouble();
        return $this->suiteRunsServiceDouble;
    }

    public function reapStaleRuns(): int
    {
        return 0;
    }

    public function findRunHoldingSlot(string $runSlot): ?AgentEvalSuiteRun
    {
        return $this->runHoldingSlot;
    }

    public function findRun(int $agentEvalSuiteRunId): ?AgentEvalSuiteRun
    {
        $openedRun = $this->suiteRunsServiceDouble?->openedAgentEvalSuiteRun;
        return $openedRun !== null && (int)$openedRun->id === $agentEvalSuiteRunId ? $openedRun : null;
    }

    protected function dispatchRunMessage(AgentEvalSuiteRun $agentEvalSuiteRun): void
    {
        $this->dispatchedRunIds[] = (int)$agentEvalSuiteRun->id;
    }

    public function abortRun(int $agentEvalSuiteRunId, string $endReason, array $fromStatuses = AgentEvalSuiteRun::ACTIVE_STATUSES, string $status = AgentEvalSuiteRun::STATUS_ABORTED): bool
    {
        $this->abortedRuns[] = $agentEvalSuiteRunId . ':' . $endReason . ':' . $status;
        return true;
    }

    public function claimRun(int $agentEvalSuiteRunId): bool
    {
        $this->claimedRunIds[] = $agentEvalSuiteRunId;
        return $this->claimSucceeds;
    }

    protected function isRunningInCli(): bool
    {
        return $this->runningInCli;
    }

    protected function waitForChildProcess(int $agentEvalSuiteRunId): ?int
    {
        $this->childProcessRunIds[] = $agentEvalSuiteRunId;
        return 0;
    }

    protected function logRunIssue(\Throwable $throwable, int $agentEvalSuiteRunId, string $step, string $logLevel = 'error'): void
    {
    }
}
