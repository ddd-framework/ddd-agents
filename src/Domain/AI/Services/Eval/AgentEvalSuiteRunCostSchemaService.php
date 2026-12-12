<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRunModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;

/**
 * Whether `AgentEvalSuiteRuns` holds the cost columns of a stored run (`casesNotRun`, `totalCostInUSD`, `runCosts`,
 * added in 2.4.0). The code runs before their DDL: until the three columns exist the repository of the stored runs reads
 * and writes the other columns only (a loaded run leaves them null, 0 for `casesNotRun`; a stored run keeps its cost in
 * its result files only), and the cost estimate of a judged run falls back to its constant. The probe and its cache are
 * those of {@see AgentConnectionAddedColumnsSchemaService}.
 */
class AgentEvalSuiteRunCostSchemaService extends AgentConnectionAddedColumnsSchemaService
{
    /** @var string The prefix of the cache key of the table's complete verdict */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.evalSuiteRunCostSchema.complete.';

    /** @var string[] The columns of a stored run added for its cost */
    public const array COST_COLUMNS = ['casesNotRun', 'totalCostInUSD', 'runCosts'];

    protected function getProbedColumnsByTableName(): array
    {
        return [(string)DBAgentEvalSuiteRunModel::getTableName() => static::COST_COLUMNS];
    }

    /** Whether a stored run may carry its cost (the columns exist) */
    public function areCostColumnsAvailable(): bool
    {
        return $this->isAddedSchemaComplete();
    }
}
