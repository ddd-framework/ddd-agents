<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs;

use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingOverridesTrait;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\DDDService;

/**
 * The background jobs of conversations: readable exactly when the conversation is, on the row's own copy of the
 * conversation's account ({@see AgentAccountRightsService::applyAccountReadRights()}, no join). Update and delete
 * follow the read rights; nothing is created with the rights on (the service writes with the rights lifted, or by
 * atomic SQL). No registry cache: a job's row changes under every check. A job read with an end state carries no
 * live status, also a row an older version stored with its last reading ({@see postProcessAfterMapping()}).
 *
 * @method AgentBackgroundJob find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @property DBAgentBackgroundJobModel $ormInstance
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAgentBackgroundJob extends DBEntity
{
    use PrivateConversationContentMappingOverridesTrait;

    public const string BASE_ENTITY_CLASS = AgentBackgroundJob::class;
    public const string BASE_ORM_MODEL = DBAgentBackgroundJobModel::class;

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

    /** New rows come only from the package's service (rights switched off); with rights on nothing is created */
    public static function applyCreateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $queryBuilder->andWhere('1 = 0');
        return true;
    }

    /**
     * A terminal state wins over a stale live status: a row whose end left the last reading in place (rows stored
     * before every end cleared it) is read without it. Only clears a loaded value, never fills one in.
     */
    public function postProcessAfterMapping(DefaultObject|null &$entity): DefaultObject|null
    {
        if ($entity instanceof AgentBackgroundJob) {
            $entity->clearLiveStatusWhenEnded();
        }
        return parent::postProcessAfterMapping($entity);
    }
}
