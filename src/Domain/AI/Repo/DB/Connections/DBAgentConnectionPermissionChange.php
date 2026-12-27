<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingOverridesTrait;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\AuthService;

/**
 * The permission history, read through the connection's owner; the screens read with their own filter (the
 * connections the viewer sees) and the rights switched off.
 *
 * @method AgentConnectionPermissionChange find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistrCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentConnectionPermissionChange update(AgentConnectionPermissionChange &$entity, int $depth = 1)
 * @property DBAgentConnectionPermissionChangeModel $ormObject
 */
class DBAgentConnectionPermissionChange extends DBEntity
{
    use PrivateConversationContentMappingOverridesTrait;

    public const string BASE_ENTITY_CLASS = AgentConnectionPermissionChange::class;
    public const string BASE_ORM_MODEL = DBAgentConnectionPermissionChangeModel::class;

    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $account = AuthService::instance()->getAccount();
        $alias = static::getBaseModelAlias();
        $queryBuilder->andWhere(
            "$alias.agentConnectionId IN (SELECT rightsConnection.id FROM " . DBAgentConnectionModel::class . " rightsConnection WHERE rightsConnection.accountId = :rightsAccountId)"
        )->setParameter('rightsAccountId', (int)($account->id ?? 0));
        return true;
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
