<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\DDDService;

/**
 * @method AIConversationFileChange find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @property DBAIConversationFileChangeModel $ormInstance
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAIConversationFileChange extends DBEntity
{
    public const string BASE_ENTITY_CLASS = AIConversationFileChange::class;
    public const string BASE_ORM_MODEL = DBAIConversationFileChangeModel::class;

    /**
     * Read rights through the owning conversation's account
     * ({@see AgentAccountRightsService::applyAccountReadRights()}), like the message rows: a file change is no more
     * public than the conversation whose tool call made it. The recording itself runs with the rights lifted (a worker
     * has no auth account).
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        return $agentAccountRightsService->applyAccountReadRights($queryBuilder, static::getBaseModelAlias(), 'aiConversation');
    }
}
