<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings;

use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSetting;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\DDDService;

/**
 * The repository of {@see AgentRuntimeSetting}. Only a reader of every agent row reads, writes or deletes a row
 * ({@see AgentAccountRightsService::isAuthenticatedAccountReaderOfAllAgentRows()}); the settings service lifts the
 * rights for its own reads and writes, behind the access check of its caller.
 *
 * @method AgentRuntimeSetting find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentRuntimeSetting update(DefaultObject &$entity, int $depth = 1)
 * @property DBAgentRuntimeSettingModel $ormInstance
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAgentRuntimeSetting extends DBEntity
{
    public const string BASE_ENTITY_CLASS = AgentRuntimeSetting::class;
    public const string BASE_ORM_MODEL = DBAgentRuntimeSettingModel::class;

    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyRightsOfReadersOfAllAgentRows($queryBuilder);
    }

    public static function applyUpdateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyRightsOfReadersOfAllAgentRows($queryBuilder);
    }

    public static function applyDeleteRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyRightsOfReadersOfAllAgentRows($queryBuilder);
    }

    /**
     * No condition for a reader of every agent row, no row for anyone else.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool true where a condition was added
     */
    protected static function applyRightsOfReadersOfAllAgentRows(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        if ($agentAccountRightsService->isAuthenticatedAccountReaderOfAllAgentRows()) {
            return false;
        }
        $baseModelAlias = static::getBaseModelAlias();
        $queryBuilder->andWhere("$baseModelAlias.id is null");
        return true;
    }
}
