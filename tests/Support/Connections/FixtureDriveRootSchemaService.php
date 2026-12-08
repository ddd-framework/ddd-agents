<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootSchemaService;

/** The schema check of the drive roots without a database: the column `filesLevel` exists while `$isColumnPresent` */
class FixtureDriveRootSchemaService extends AgentConnectionDriveRootSchemaService
{
    public function __construct(public bool $isColumnPresent = true)
    {
    }

    protected function probeTable(string $tableName, array $columnNames): ?string
    {
        return $this->isColumnPresent ? null : "a column of $tableName is missing (filesLevel)";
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
