<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Evals;

use DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService;

/** The estimate of a host whose usage log is on (the package's test kernel has none). */
class AgentEvalRunEstimateServiceWithUsageLogDouble extends AgentEvalRunEstimateService
{
    protected function isUsageLogEnabled(): bool
    {
        return true;
    }
}
