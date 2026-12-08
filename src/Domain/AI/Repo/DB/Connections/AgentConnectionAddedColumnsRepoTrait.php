<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * The repository of a table that gained columns in a version of the connections, before the host ran their DDL:
 * reads select only the columns the table has, the missing ones are not mapped (the entity keeps its default), writes
 * leave them out. Nothing changes once the schema is complete. The class names its schema service
 * ({@see getAddedColumnsSchemaService()}).
 */
trait AgentConnectionAddedColumnsRepoTrait
{
    abstract public static function getAddedColumnsSchemaService(): AgentConnectionAddedColumnsSchemaService;

    protected function buildFindQueryBuilder(DoctrineQueryBuilder|string|int $idOrQueryBuilder): DoctrineQueryBuilder
    {
        $queryBuilder = parent::buildFindQueryBuilder($idOrQueryBuilder);
        static::getAddedColumnsSchemaService()->narrowSelectToStoredColumns($queryBuilder, static::BASE_ORM_MODEL);
        return $queryBuilder;
    }

    public function mapPropertyToEntity(
        DefaultObject &$entity,
        string $propertyName,
        array $initiatorClasses = [],
        bool $useEntityRegistryCache = true
    ) {
        if (static::getAddedColumnsSchemaService()->isMissingColumnOfModel(static::BASE_ORM_MODEL, $propertyName)) {
            return;
        }
        return parent::mapPropertyToEntity($entity, $propertyName, $initiatorClasses, $useEntityRegistryCache);
    }

    public function mapToRepository(DefaultObject &$entity, ?array $restrictToPropertyNames = null): bool
    {
        $mapped = parent::mapToRepository($entity, $restrictToPropertyNames);
        if (isset($this->ormInstance)) {
            static::getAddedColumnsSchemaService()->removeMissingColumnsFromModel($this->ormInstance);
        }
        return $mapped;
    }
}
