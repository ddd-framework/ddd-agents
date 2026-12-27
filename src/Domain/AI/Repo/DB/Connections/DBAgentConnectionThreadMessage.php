<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingTrait;
use DDD\Infrastructure\Services\AuthService;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * Rows of a connection, read through the connection's owner.
 *
 * @method AgentConnectionThreadMessage find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistrCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method AgentConnectionThreadMessage update(AgentConnectionThreadMessage &$entity, int $depth = 1)
 * @property DBAgentConnectionThreadMessageModel $ormObject
 */
class DBAgentConnectionThreadMessage extends DBEntity
{
    use AgentConnectionThreadMessageStepSchemaRepoTrait, PrivateConversationContentMappingTrait {
        AgentConnectionThreadMessageStepSchemaRepoTrait::mapToRepository as protected mapToRepositoryWithPlainContent;
    }

    /**
     * The write of the entity onto the model (the step columns left out before their DDL) with the content of a
     * private conversation encoded ({@see PrivateConversationContentMappingTrait}).
     */
    public function mapToRepository(DefaultObject &$entity, ?array $restrictToPropertyNames = null): bool
    {
        $mapped = $this->mapToRepositoryWithPlainContent($entity, $restrictToPropertyNames);
        if ($mapped) {
            $this->encodePrivateContentOfOrmInstance($entity);
        }
        return $mapped;
    }

    /**
     * The read of the row into the entity with the content of a private conversation decoded for the read; the model
     * keeps the stored form.
     */
    public function mapToEntity(bool $useEntityRegistryCache = true, array $initiatorClasses = []): ?DefaultObject
    {
        $storedValuesByColumn = $this->decodePrivateContentOfOrmInstanceForRead();
        try {
            return parent::mapToEntity($useEntityRegistryCache, $initiatorClasses);
        } finally {
            $this->restoreStoredContentOfOrmInstance($storedValuesByColumn);
        }
    }

    public const string BASE_ENTITY_CLASS = AgentConnectionThreadMessage::class;
    public const string BASE_ORM_MODEL = DBAgentConnectionThreadMessageModel::class;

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
