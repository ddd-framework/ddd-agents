<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\FileChanges;

use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingTrait;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Repo\DB\Connections\AgentConnectionAddedColumnsRepoTrait;
use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangeSchemaService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\DDDService;

/**
 * @method AIConversationFileChange find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @property DBAIConversationFileChangeModel $ormInstance
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAIConversationFileChange extends DBEntity
{
    /**
     * Before the host ran the DDL of the download columns (`sourceUrl`, `agentBackgroundJobId`, `fileRole`) reads
     * select only the columns the table has and the three stay null, writes leave them out
     * ({@see AIConversationFileChangeSchemaService}).
     */
    use AgentConnectionAddedColumnsRepoTrait, PrivateConversationContentMappingTrait {
        AgentConnectionAddedColumnsRepoTrait::mapToRepository as protected mapToRepositoryWithPlainContent;
    }

    /**
     * The write of the entity onto the model (the added columns removed before their DDL) with the content of a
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

    public const string BASE_ENTITY_CLASS = AIConversationFileChange::class;
    public const string BASE_ORM_MODEL = DBAIConversationFileChangeModel::class;

    public static function getAddedColumnsSchemaService(): AgentConnectionAddedColumnsSchemaService
    {
        /** @var AIConversationFileChangeSchemaService $aiConversationFileChangeSchemaService */
        $aiConversationFileChangeSchemaService = DDDService::instance()->getService(AIConversationFileChangeSchemaService::class);
        return $aiConversationFileChangeSchemaService;
    }

    /**
     * Read rights through the owning conversation's account
     * ({@see AgentAccountRightsService::applyAccountReadRights()}), like the message rows: a file change is no more
     * public than the conversation whose tool call made it. The recording itself runs with the rights lifted (a worker
     * has no auth account).
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        return $agentAccountRightsService->applyAccountReadRights($queryBuilder, static::getBaseModelAlias(), 'aiConversation');
    }
}
