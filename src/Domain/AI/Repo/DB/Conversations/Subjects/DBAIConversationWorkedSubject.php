<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\Subjects;

use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubject;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\DDDService;

/**
 * The records conversations worked on: readable exactly when the conversation is, on the row's own copy of the
 * conversation's account ({@see AgentAccountRightsService::applyAccountReadRights()}, no join). Update and delete
 * follow the read rights; the writer runs with the rights lifted (a worker has no auth account).
 *
 * @method AIConversationWorkedSubject find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @property DBAIConversationWorkedSubjectModel $ormInstance
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAIConversationWorkedSubject extends DBEntity
{
    public const string BASE_ENTITY_CLASS = AIConversationWorkedSubject::class;
    public const string BASE_ORM_MODEL = DBAIConversationWorkedSubjectModel::class;

    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        return $agentAccountRightsService->applyAccountReadRights($queryBuilder, static::getBaseModelAlias());
    }

    public static function applyUpdateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyReadRightsQuery($queryBuilder);
    }

    public static function applyDeleteRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyReadRightsQuery($queryBuilder);
    }
}
