<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService;

/** The run-costs service with the stored runs' summed costs given by the test (null = no stored run can be read). */
class AgentEvalRunCostsServiceWithStoredRunsDouble extends AgentEvalRunCostsService
{
    /** @var AgentEvalRunCosts|null The summed costs of the newest stored runs */
    public ?AgentEvalRunCosts $storedRunCosts = null;

    protected function findJudgeCostsOfNewestStoredRuns(): ?AgentEvalRunCosts
    {
        return $this->storedRunCosts;
    }
}
