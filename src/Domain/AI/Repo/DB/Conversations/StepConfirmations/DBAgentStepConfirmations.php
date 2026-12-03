<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AgentStepConfirmations|null find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBAgentStepConfirmations extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAgentStepConfirmation::class;
    public const string BASE_ENTITY_SET_CLASS = AgentStepConfirmations::class;
}
