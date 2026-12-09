<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVersion;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\AuthService;

/**
 * Versions of a signature, read through the owner of the signature's connection. Append-only: with the rights on,
 * nothing is created, changed or removed (the package's service writes with the rights switched off). Since 0.43.0.
 *
 * @method AgentConnectionMailSignatureVersion find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistrCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentConnectionMailSignatureVersion update(AgentConnectionMailSignatureVersion &$entity, int $depth = 1)
 * @property DBAgentConnectionMailSignatureVersionModel $ormObject
 */
class DBAgentConnectionMailSignatureVersion extends DBEntity
{
    public const string BASE_ENTITY_CLASS = AgentConnectionMailSignatureVersion::class;
    public const string BASE_ORM_MODEL = DBAgentConnectionMailSignatureVersionModel::class;

    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $account = AuthService::instance()->getAccount();
        $alias = static::getBaseModelAlias();
        $queryBuilder->andWhere(
            "$alias.agentConnectionMailSignatureId IN (SELECT rightsSignature.id FROM " . DBAgentConnectionMailSignatureModel::class . " rightsSignature, "
            . DBAgentConnectionModel::class . " rightsConnection WHERE rightsSignature.agentConnectionId = rightsConnection.id AND rightsConnection.accountId = :rightsAccountId)"
        )->setParameter('rightsAccountId', (int)($account->id ?? 0));
        return true;
    }

    /** Append-only: with the rights on, no version is changed */
    public static function applyUpdateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $queryBuilder->andWhere('1 = 0');
        return true;
    }

    public static function applyDeleteRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyUpdateRightsQuery($queryBuilder);
    }

    public static function applyCreateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyUpdateRightsQuery($queryBuilder);
    }
}
