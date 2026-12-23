<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;
use DDD\Infrastructure\Services\DDDService;

/**
 * Every column the stored runs gained after their table: the cost columns ({@see AgentEvalSuiteRunCostSchemaService},
 * 2.4.0) and the job columns ({@see AgentEvalSuiteRunJobSchemaService}, 3.19.0), each group probed on its own, so a
 * host that ran one DDL and not the other reads and writes every column it has. The repository of the stored runs asks
 * this service ({@see \DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRun::getAddedColumnsSchemaService()});
 * it probes nothing itself.
 */
class AgentEvalSuiteRunAddedColumnsSchemaService extends AgentConnectionAddedColumnsSchemaService
{
    /** @var string The prefix of the cache key of the table's complete verdict (unused: the groups keep their own) */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.evalSuiteRunAddedColumns.complete.';

    protected function getProbedColumnsByTableName(): array
    {
        return [];
    }

    /** The missing columns of both groups (empty once both DDLs ran). */
    public function findMissingColumnsOfModel(string $modelClass): array
    {
        $missingColumns = [];
        foreach ($this->getColumnGroupSchemaServices() as $columnGroupSchemaService) {
            array_push($missingColumns, ...$columnGroupSchemaService->findMissingColumnsOfModel($modelClass));
        }
        return array_values(array_unique($missingColumns));
    }

    /** Null when both groups are complete; else what is missing of either. */
    public function findMissingSchemaReason(): ?string
    {
        $missingSchemaReasons = [];
        foreach ($this->getColumnGroupSchemaServices() as $columnGroupSchemaService) {
            $missingSchemaReason = $columnGroupSchemaService->findMissingSchemaReason();
            if ($missingSchemaReason !== null) {
                $missingSchemaReasons[] = $missingSchemaReason;
            }
        }
        return $missingSchemaReasons === [] ? null : implode('; ', $missingSchemaReasons);
    }

    /** Forgets what both groups probed. */
    public function forgetProbedSchema(): void
    {
        foreach ($this->getColumnGroupSchemaServices() as $columnGroupSchemaService) {
            $columnGroupSchemaService->forgetProbedSchema();
        }
        parent::forgetProbedSchema();
    }

    /**
     * The services of the column groups (override point: a host adds its own group).
     *
     * @return AgentConnectionAddedColumnsSchemaService[]
     */
    protected function getColumnGroupSchemaServices(): array
    {
        /** @var AgentEvalSuiteRunCostSchemaService $agentEvalSuiteRunCostSchemaService */
        $agentEvalSuiteRunCostSchemaService = DDDService::instance()->getService(AgentEvalSuiteRunCostSchemaService::class);
        /** @var AgentEvalSuiteRunJobSchemaService $agentEvalSuiteRunJobSchemaService */
        $agentEvalSuiteRunJobSchemaService = DDDService::instance()->getService(AgentEvalSuiteRunJobSchemaService::class);
        return [$agentEvalSuiteRunCostSchemaService, $agentEvalSuiteRunJobSchemaService];
    }
}
