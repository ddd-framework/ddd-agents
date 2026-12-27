<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls;

use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingOverridesTrait;
use DDD\Domain\AI\Entities\Conversations\WriteToolCalls\AgentWriteToolCall;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;

/**
 * Read rights: a reader of the whole audit ({@see AgentAccountRightsService::isAccountReaderOfAllWriteToolCalls()},
 * by default a reader of every agent row) reads every row; anyone else {@see AgentAccountRightsService::applyAccountReadRights()}
 * on the row's `accountId` (the rows of its own calls, nobody without an account none). No account
 * creates, changes or deletes a row with its own rights.
 *
 * @method AgentWriteToolCall find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentWriteToolCall update(DefaultObject &$entity, int $depth = 1)
 * @property DBAgentWriteToolCallModel $ormInstance
 */
class DBAgentWriteToolCall extends DBEntity
{
    use PrivateConversationContentMappingOverridesTrait;

    public const string BASE_ENTITY_CLASS = AgentWriteToolCall::class;

    public const string BASE_ORM_MODEL = DBAgentWriteToolCallModel::class;

    /**
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        $authAccount = AuthService::instance()->getAccount();
        if ($authAccount instanceof Account && $agentAccountRightsService->isAccountReaderOfAllWriteToolCalls($authAccount)) {
            // a reader of the whole audit: no condition added
            return false;
        }
        return $agentAccountRightsService->applyAccountReadRights($queryBuilder, static::getBaseModelAlias());
    }

    /**
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyUpdateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $baseModelAlias = static::getBaseModelAlias();
        $queryBuilder->andWhere("$baseModelAlias.id is null");
        return true;
    }

    /**
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyCreateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyUpdateRightsQuery($queryBuilder);
    }

    /**
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyDeleteRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyUpdateRightsQuery($queryBuilder);
    }
}
