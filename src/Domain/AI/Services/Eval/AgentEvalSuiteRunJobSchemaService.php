<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRunModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;

/**
 * Whether `AgentEvalSuiteRuns` holds the job columns of a run (added in 3.19.0: the run row written at the start and
 * kept live, {@see JOB_COLUMNS}). The code runs before their DDL: until every column exists the repository of the
 * stored runs reads and writes the other columns only, a console run keeps no live row and takes no run slot (it runs
 * as before), and the admin start refuses with `eval_run_schema_missing`. The probe and its cache are those of
 * {@see AgentConnectionAddedColumnsSchemaService}.
 */
class AgentEvalSuiteRunJobSchemaService extends AgentConnectionAddedColumnsSchemaService
{
    /** @var string The prefix of the cache key of the table's complete verdict */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.evalSuiteRunJobSchema.complete.';

    /** @var string[] The columns of a run added for its live record */
    public const array JOB_COLUMNS = [
        'status', 'endReason', 'origin', 'startedByAccountId', 'stopRequestedAt', 'stopRequestedByAccountId', 'heartbeatAt',
        'activeRunSlot', 'maxCostInUSD', 'estimatedCostInUSD', 'costEstimate', 'selection', 'selectionSignature',
        'casesPlanned', 'casesSkipped', 'casesWithoutVerdict', 'progress', 'stage', 'followUpOfAgentEvalSuiteRunId',
    ];

    protected function getProbedColumnsByTableName(): array
    {
        return [(string)DBAgentEvalSuiteRunModel::getTableName() => static::JOB_COLUMNS];
    }

    /** Whether a run may carry its live record (the columns exist) */
    public function areJobColumnsAvailable(): bool
    {
        return $this->isAddedSchemaComplete();
    }
}
