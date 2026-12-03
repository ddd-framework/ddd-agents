<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\AuthService;

/**
 * The step confirmations of an account's conversations.
 *
 * @method AgentStepConfirmation find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistrCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentStepConfirmation update(AgentStepConfirmation &$entity, int $depth = 1)
 * @property DBAgentStepConfirmationModel $ormObject
 */
class DBAgentStepConfirmation extends DBEntity
{
    public const string BASE_ENTITY_CLASS = AgentStepConfirmation::class;
    public const string BASE_ORM_MODEL = DBAgentStepConfirmationModel::class;

    /**
     * Read only by the account that owns the row (the conversation's owner); the package's service reads and writes with
     * the rights restrictions switched off after its own check.
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $account = AuthService::instance()->getAccount();
        $alias = static::getBaseModelAlias();
        $queryBuilder->andWhere("$alias.accountId = :rightsAccountId")->setParameter('rightsAccountId', (int)($account->id ?? 0));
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
