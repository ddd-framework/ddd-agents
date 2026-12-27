<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\Memories;

use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingOverridesTrait;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\DDDService;

/**
 * The repository of {@see AgentMemory}. Read rights follow the memory's scope
 * ({@see AgentAccountRightsService::applyAgentMemoryReadRights()}): an account reads its own account-level memories and
 * the memories of every space it may read — those of a shared space are shared by its members, whoever stated them
 * (the row's `accountId` is provenance only and may be empty); a reader of every memory reads all.
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAgentMemory extends DBEntity
{
    use PrivateConversationContentMappingOverridesTrait;

    public const string BASE_ENTITY_CLASS = AgentMemory::class;
    public const string BASE_ORM_MODEL = DBAgentMemoryModel::class;

    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        return $agentAccountRightsService->applyAgentMemoryReadRights($queryBuilder, static::getBaseModelAlias());
    }
}
