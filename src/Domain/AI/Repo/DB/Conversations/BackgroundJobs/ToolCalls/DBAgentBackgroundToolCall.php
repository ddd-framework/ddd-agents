<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingOverridesTrait;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\DDDService;

/**
 * The tool-call data of background jobs: readable exactly when the conversation is, on the row's own copy of the
 * conversation's account ({@see AgentAccountRightsService::applyAccountReadRights()}, no join). Update and delete
 * follow the read rights; nothing is created with the rights on (the service writes with the rights lifted, or by
 * atomic SQL). No registry cache: the worker and the turn change the row under each other.
 *
 * @method AgentBackgroundToolCall find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @property DBAgentBackgroundToolCallModel $ormInstance
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAgentBackgroundToolCall extends DBEntity
{
    use PrivateConversationContentMappingOverridesTrait;

    public const string BASE_ENTITY_CLASS = AgentBackgroundToolCall::class;
    public const string BASE_ORM_MODEL = DBAgentBackgroundToolCallModel::class;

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
}
