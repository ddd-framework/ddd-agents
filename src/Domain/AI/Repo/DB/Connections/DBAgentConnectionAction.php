<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingTrait;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Infrastructure\Services\AuthService;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * Rows of a connection, read through the connection's owner.
 *
 * @method AgentConnectionAction find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistrCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentConnectionAction update(AgentConnectionAction &$entity, int $depth = 1)
 * @property DBAgentConnectionActionModel $ormObject
 */
class DBAgentConnectionAction extends DBEntity
{
    use AgentConnectionPermissionsSchemaRepoTrait, PrivateConversationContentMappingTrait {
        AgentConnectionPermissionsSchemaRepoTrait::mapToRepository as protected mapToRepositoryWithPlainContent;
    }

    /** The row written with the content of a private conversation encoded (after the added columns are pruned) */
    public function mapToRepository(DefaultObject &$entity, ?array $restrictToPropertyNames = null): bool
    {
        $mapped = $this->mapToRepositoryWithPlainContent($entity, $restrictToPropertyNames);
        if ($mapped) {
            $this->encodePrivateContentOfOrmInstance($entity);
        }
        return $mapped;
    }

    /** The read of the row with the content of a private conversation decoded; the model keeps the stored form */
    public function mapToEntity(bool $useEntityRegistryCache = true, array $initiatorClasses = []): ?DefaultObject
    {
        $storedValuesByColumn = $this->decodePrivateContentOfOrmInstanceForRead();
        try {
            return parent::mapToEntity($useEntityRegistryCache, $initiatorClasses);
        } finally {
            $this->restoreStoredContentOfOrmInstance($storedValuesByColumn);
        }
    }

    public const string BASE_ENTITY_CLASS = AgentConnectionAction::class;
    public const string BASE_ORM_MODEL = DBAgentConnectionActionModel::class;

    /**
     * Read through its connection: only rows of a connection the signed-in account owns. System work reads with the
     * rights restrictions switched off.
     */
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

    /** New rows come only from the package's services (rights switched off); with rights on nothing is created */
    public static function applyCreateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $queryBuilder->andWhere('1 = 0');
        return true;
    }
}
