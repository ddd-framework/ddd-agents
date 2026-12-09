<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Repo\DB\Connections\AgentConnectionAddedColumnsRepoSetTrait;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AIConversationFileChanges find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAIConversationFileChanges extends DBEntitySet
{
    use AgentConnectionAddedColumnsRepoSetTrait;

    public const string BASE_REPO_CLASS = DBAIConversationFileChange::class;
    public const string BASE_ENTITY_SET_CLASS = AIConversationFileChanges::class;
}
