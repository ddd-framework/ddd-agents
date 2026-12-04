<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AgentBackgroundJobs|null find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAgentBackgroundJobs extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAgentBackgroundJob::class;
    public const string BASE_ENTITY_SET_CLASS = AgentBackgroundJobs::class;
}
