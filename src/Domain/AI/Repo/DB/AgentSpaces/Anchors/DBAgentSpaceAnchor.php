<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\AgentSpaces\Anchors;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;

/**
 * The repository of the space anchors.
 *
 * READ RIGHTS: an account reads the anchor of its own personal space and the anchors of the shared spaces of the
 * audiences it belongs to ({@see AgentSpaceAnchorsService::findSharedAudienceKeysOfMember()}); a reader of every space
 * ({@see AgentAccountRightsService::isAccountReaderOfAllAgentSpaces()}) reads every anchor; nobody else reads any (a
 * record anchor neither: this release has no rule for it).
 * WRITE RIGHTS: only a reader of every space. The anchors are written by {@see AgentSpaceAnchorsService} with the rights
 * lifted, after its own checks; no client writes one.
 *
 * @method AgentSpaceAnchor find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentSpaceAnchor update(DefaultObject &$entity, int $depth = 1)
 * @property DBAgentSpaceAnchorModel $ormInstance
 */
class DBAgentSpaceAnchor extends DBEntity
{
    public const string BASE_ENTITY_CLASS = AgentSpaceAnchor::class;
    public const string BASE_ORM_MODEL = DBAgentSpaceAnchorModel::class;

    /**
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool true = a condition was added (the expand join merges it only then)
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $alias = static::getBaseModelAlias();
        /** @var Account|null $authAccount */
        $authAccount = AuthService::instance()->getAccount();
        if (!$authAccount || !isset($authAccount->id)) {
            $queryBuilder->andWhere("{$alias}.id is null");
            return true;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        if ($agentAccountRightsService->isAccountReaderOfAllAgentSpaces($authAccount)) {
            return false;
        }
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        $sharedAudienceKeys = $agentSpaceAnchorsService->findSharedAudienceKeysOfMember($authAccount);
        $queryBuilder->setParameter('agentSpaceAnchorRightsAuthAccountId', (int)$authAccount->id)
            ->setParameter('agentSpaceAnchorRightsPersonalKind', AgentSpaceAnchor::KIND_PERSONAL);
        $personalCondition = "({$alias}.kind = :agentSpaceAnchorRightsPersonalKind AND {$alias}.personalAccountId = :agentSpaceAnchorRightsAuthAccountId)";
        if ($sharedAudienceKeys === []) {
            $queryBuilder->andWhere($personalCondition);
            return true;
        }
        $queryBuilder->andWhere(
            "({$personalCondition} OR ({$alias}.kind = :agentSpaceAnchorRightsSharedKind AND {$alias}.sharedAudienceKey IN (:agentSpaceAnchorRightsSharedAudienceKeys)))"
        )->setParameter('agentSpaceAnchorRightsSharedKind', AgentSpaceAnchor::KIND_SHARED)
            ->setParameter('agentSpaceAnchorRightsSharedAudienceKeys', $sharedAudienceKeys);
        return true;
    }

    /**
     * Only a reader of every space writes an anchor through the rights; the service writes with the rights lifted.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyUpdateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        /** @var Account|null $authAccount */
        $authAccount = AuthService::instance()->getAccount();
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        if ($authAccount && $agentAccountRightsService->isAccountReaderOfAllAgentSpaces($authAccount)) {
            return false;
        }
        $queryBuilder->andWhere(static::getBaseModelAlias() . '.id is null');
        return true;
    }
}
