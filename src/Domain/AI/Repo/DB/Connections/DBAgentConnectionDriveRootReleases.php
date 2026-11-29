<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootReleases;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AgentConnectionDriveRootReleases|null find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBAgentConnectionDriveRootReleases extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAgentConnectionDriveRootRelease::class;
    public const string BASE_ENTITY_SET_CLASS = AgentConnectionDriveRootReleases::class;
}
