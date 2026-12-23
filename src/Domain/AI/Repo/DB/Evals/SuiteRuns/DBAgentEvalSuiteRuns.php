<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Evals\SuiteRuns;

use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRuns;
use DDD\Domain\AI\Repo\DB\Connections\AgentConnectionAddedColumnsRepoSetTrait;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AgentEvalSuiteRuns find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBAgentEvalSuiteRuns extends DBEntitySet
{
    /** Reads only the columns the table has: the cost or the job columns may still miss ({@see DBAgentEvalSuiteRun}). */
    use AgentConnectionAddedColumnsRepoSetTrait;

    public const string BASE_REPO_CLASS = DBAgentEvalSuiteRun::class;
    public const string BASE_ENTITY_SET_CLASS = AgentEvalSuiteRuns::class;
}
