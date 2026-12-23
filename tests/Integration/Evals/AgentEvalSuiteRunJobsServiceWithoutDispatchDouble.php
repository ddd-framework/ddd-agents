<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Evals;

use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService;

/**
 * The jobs service of a host whose usage log is on, without a broker: a started run's message is recorded, never
 * handled (the test process is a CLI process: a handled message would start the suite command).
 */
class AgentEvalSuiteRunJobsServiceWithoutDispatchDouble extends AgentEvalSuiteRunJobsService
{
    /** @var int[] The runs whose message would have been dispatched */
    public array $dispatchedRunIds = [];

    protected function isUsageLogEnabled(): bool
    {
        return true;
    }

    protected function getEstimateService(): AgentEvalRunEstimateService
    {
        return new AgentEvalRunEstimateServiceWithUsageLogDouble();
    }

    protected function dispatchRunMessage(AgentEvalSuiteRun $agentEvalSuiteRun): void
    {
        $this->dispatchedRunIds[] = (int)$agentEvalSuiteRun->id;
    }
}
