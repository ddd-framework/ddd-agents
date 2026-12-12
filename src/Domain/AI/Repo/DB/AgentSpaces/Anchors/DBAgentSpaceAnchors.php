<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\AgentSpaces\Anchors;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchors;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AgentSpaceAnchors find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBAgentSpaceAnchors extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAgentSpaceAnchor::class;
    public const string BASE_ENTITY_SET_CLASS = AgentSpaceAnchors::class;
}
