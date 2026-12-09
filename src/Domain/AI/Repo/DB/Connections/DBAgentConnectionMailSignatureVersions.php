<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVersions;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AgentConnectionMailSignatureVersions|null find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBAgentConnectionMailSignatureVersions extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAgentConnectionMailSignatureVersion::class;
    public const string BASE_ENTITY_SET_CLASS = AgentConnectionMailSignatureVersions::class;
}
