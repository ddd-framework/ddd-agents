<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AgentConnectionThreadMessages|null find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBAgentConnectionThreadMessages extends DBEntitySet
{
    use AgentConnectionAddedColumnsRepoSetTrait;

    public const string BASE_REPO_CLASS = DBAgentConnectionThreadMessage::class;
    public const string BASE_ENTITY_SET_CLASS = AgentConnectionThreadMessages::class;
}
