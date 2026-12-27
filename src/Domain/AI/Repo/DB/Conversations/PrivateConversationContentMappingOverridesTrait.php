<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations;

use DDD\Domain\Base\Entities\DefaultObject;

/**
 * The mapping of a DB repository without own `mapToRepository()` / `mapToEntity()`, with the content of private
 * conversations passing the codec ({@see PrivateConversationContentMappingTrait}).
 */
trait PrivateConversationContentMappingOverridesTrait
{
    use PrivateConversationContentMappingTrait;

    public function mapToRepository(DefaultObject &$entity, ?array $restrictToPropertyNames = null): bool
    {
        $mapped = parent::mapToRepository($entity, $restrictToPropertyNames);
        if ($mapped) {
            $this->encodePrivateContentOfOrmInstance($entity);
        }
        return $mapped;
    }

    public function mapToEntity(bool $useEntityRegistryCache = true, array $initiatorClasses = []): ?DefaultObject
    {
        $storedValuesByColumn = $this->decodePrivateContentOfOrmInstanceForRead();
        try {
            return parent::mapToEntity($useEntityRegistryCache, $initiatorClasses);
        } finally {
            $this->restoreStoredContentOfOrmInstance($storedValuesByColumn);
        }
    }
}
