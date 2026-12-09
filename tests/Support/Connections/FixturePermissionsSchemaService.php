<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionsSchemaService;

/**
 * The schema check of the permissions management without a database. The package kernel registers it with the
 * columns missing (the state before the DDL: every connection behaves as before, nothing is written to the history);
 * a test of the permissions management sets `$isSchemaPresent` and replaces the history service.
 */
class FixturePermissionsSchemaService extends AgentConnectionPermissionsSchemaService
{
    public bool $isSchemaPresent = false;

    public function hasConnectionPermissionColumns(): bool
    {
        return $this->isSchemaPresent;
    }

    public function hasPermissionChangesTable(): bool
    {
        return $this->isSchemaPresent;
    }

    public function hasActionAccessKindColumn(): bool
    {
        return $this->isSchemaPresent;
    }

    public function findMissingColumnsOfModel(string $ormModelClass): array
    {
        return [];
    }

    protected function probeTable(string $tableName, array $columnNames): ?string
    {
        return $this->isSchemaPresent ? null : "table $tableName is missing (fixture)";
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
