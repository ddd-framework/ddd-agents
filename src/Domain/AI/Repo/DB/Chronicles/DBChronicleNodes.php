<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNodes;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method ChronicleNodes find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBChronicleNodes extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBChronicleNode::class;

    public const string BASE_ENTITY_SET_CLASS = ChronicleNodes::class;
}
