<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionChatSchemaService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\DDDService;

/**
 * The repository of a table that gained columns with the chat conversations of 0.33 (addresses, threads) before the
 * host ran their DDL: reads select only the columns the table has, the missing ones are not mapped (the entity keeps
 * its default, the behaviour of 0.32), writes leave them out. Nothing changes once the schema is complete
 * ({@see AgentConnectionChatSchemaService}).
 */
trait AgentConnectionChatSchemaRepoTrait
{
    protected function buildFindQueryBuilder(DoctrineQueryBuilder|string|int $idOrQueryBuilder): DoctrineQueryBuilder
    {
        $queryBuilder = parent::buildFindQueryBuilder($idOrQueryBuilder);
        static::getChatSchemaService()->narrowSelectToStoredColumns($queryBuilder, static::BASE_ORM_MODEL);
        return $queryBuilder;
    }

    public function mapPropertyToEntity(
        DefaultObject &$entity,
        string $propertyName,
        array $initiatorClasses = [],
        bool $useEntityRegistryCache = true
    ) {
        if (static::getChatSchemaService()->isMissingColumnOfModel(static::BASE_ORM_MODEL, $propertyName)) {
            return;
        }
        return parent::mapPropertyToEntity($entity, $propertyName, $initiatorClasses, $useEntityRegistryCache);
    }

    public function mapToRepository(DefaultObject &$entity, ?array $restrictToPropertyNames = null): bool
    {
        $mapped = parent::mapToRepository($entity, $restrictToPropertyNames);
        if (isset($this->ormInstance)) {
            static::getChatSchemaService()->removeMissingColumnsFromModel($this->ormInstance);
        }
        return $mapped;
    }

    public static function getChatSchemaService(): AgentConnectionChatSchemaService
    {
        /** @var AgentConnectionChatSchemaService $agentConnectionChatSchemaService */
        $agentConnectionChatSchemaService = DDDService::instance()->getService(AgentConnectionChatSchemaService::class);
        return $agentConnectionChatSchemaService;
    }
}
