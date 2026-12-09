<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatures;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AgentConnectionMailSignatures|null find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBAgentConnectionMailSignatures extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAgentConnectionMailSignature::class;
    public const string BASE_ENTITY_SET_CLASS = AgentConnectionMailSignatures::class;
}
