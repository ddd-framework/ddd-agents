<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Mandates;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\AuthService;

/**
 * @method AgentMandate find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentMandate update(DefaultObject &$entity, int $depth = 1)
 * @property DBAgentMandateModel $ormInstance
 */
class DBAgentMandate extends DBEntity
{
    public const string BASE_ENTITY_CLASS = AgentMandate::class;
    public const string BASE_ORM_MODEL = DBAgentMandateModel::class;

    /**
     * A mandate is the OWNER's authorization record: non-admins see only mandates of their own account.
     * A reader of every mandate ({@see AgentAccountRightsService::isAccountReaderOfAllAgentMandates()}) sees everything
     * (support/debug).
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $alias = static::getBaseModelAlias();
        /** @var Account|null $authAccount */
        $authAccount = AuthService::instance()->getAccount();
        if (!$authAccount) {
            $queryBuilder->andWhere("{$alias}.id is null");
            return true;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        if ($agentAccountRightsService->isAccountReaderOfAllAgentMandates($authAccount)) {
            return false;
        }
        $queryBuilder->andWhere("{$alias}.accountId = :mandateRightsAuthAccountId")
            ->setParameter('mandateRightsAuthAccountId', $authAccount->id);
        return true;
    }

    /**
     * A mandate is written only by the package's services after their own check (the approval of a grant, the
     * account of a revoke, the approval of an order: {@see \DDD\Domain\AI\Services\Mandates\AgentMandatesService::persistWithoutEntityRights()});
     * with the rights restrictions on nothing is changed — a generic write (an entity endpoint, a reader of every
     * mandate) never grants, widens or ends an authorization.
     */
    public static function applyUpdateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::refuseWhileRightsAreActive($queryBuilder);
    }

    public static function applyDeleteRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::refuseWhileRightsAreActive($queryBuilder);
    }

    public static function applyCreateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::refuseWhileRightsAreActive($queryBuilder);
    }

    /** No row qualifies while the rights restrictions are on; the services write with them switched off */
    protected static function refuseWhileRightsAreActive(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $queryBuilder->andWhere('1 = 0');
        return true;
    }
}
