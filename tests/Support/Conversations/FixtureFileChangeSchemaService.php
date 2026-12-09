<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Conversations;

use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangeSchemaService;

/**
 * The schema check of the file changes without a database: the download columns (`sourceUrl`, `agentBackgroundJobId`,
 * `fileRole`) exist while `$areColumnsPresent`.
 */
class FixtureFileChangeSchemaService extends AIConversationFileChangeSchemaService
{
    public function __construct(public bool $areColumnsPresent = true)
    {
    }

    protected function probeTable(string $tableName, array $columnNames): ?string
    {
        return $this->areColumnsPresent ? null : "a column of $tableName is missing (" . implode(', ', $columnNames) . ')';
    }

    protected function readCompleteVerdictFromCache(string $cacheKey): bool
    {
        return false;
    }

    protected function writeCompleteVerdictToCache(string $cacheKey): void
    {
    }

    protected function buildCompleteVerdictCacheKey(string $tableName, array $columnNames): string
    {
        return static::COMPLETE_VERDICT_CACHE_KEY_PREFIX . $tableName;
    }
}
