<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignature;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\AuthService;

/**
 * Signatures of a connection, read through the connection's owner (as its other rows). The agent's work and the admin
 * routes read and write through {@see \DDD\Domain\AI\Services\Connections\AgentConnectionMailSignatureService} with
 * the rights restrictions switched off after their own checks. Since 0.43.0.
 *
 * @method AgentConnectionMailSignature find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistrCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentConnectionMailSignature update(AgentConnectionMailSignature &$entity, int $depth = 1)
 * @property DBAgentConnectionMailSignatureModel $ormObject
 */
class DBAgentConnectionMailSignature extends DBEntity
{
    public const string BASE_ENTITY_CLASS = AgentConnectionMailSignature::class;
    public const string BASE_ORM_MODEL = DBAgentConnectionMailSignatureModel::class;

    /** Only rows of a connection the signed-in account owns; system work reads with the rights switched off */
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
