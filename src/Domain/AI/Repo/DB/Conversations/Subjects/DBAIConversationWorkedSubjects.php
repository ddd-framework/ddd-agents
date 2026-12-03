<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\Subjects;

use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubjects;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AIConversationWorkedSubjects find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAIConversationWorkedSubjects extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAIConversationWorkedSubject::class;
    public const string BASE_ENTITY_SET_CLASS = AIConversationWorkedSubjects::class;
}
