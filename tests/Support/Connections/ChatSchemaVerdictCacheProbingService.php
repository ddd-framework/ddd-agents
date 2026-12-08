<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionChatSchemaService;
use RuntimeException;

/**
 * The schema check with a shared verdict store the test holds (one array for every instance, as the shared cache is
 * for every request) and probes it counts; a failing cache and a missing table are switches
 */
class ChatSchemaVerdictCacheProbingService extends AgentConnectionChatSchemaService
{
    /** @var array<string, bool> The shared store: cache key => complete verdict */
    public static array $sharedCompleteVerdicts = [];

    /** @var string[] The tables probed by this instance */
    public array $probedTableNames = [];

    public bool $isCacheFailing = false;

    public ?string $missingTableName = null;

    protected function probeTable(string $tableName, array $columnNames): ?string
    {
        $this->probedTableNames[] = $tableName;
        return $tableName === $this->missingTableName ? "a column of $tableName is missing" : null;
    }

    protected function buildCompleteVerdictCacheKey(string $tableName, array $columnNames): string
    {
        return static::COMPLETE_VERDICT_CACHE_KEY_PREFIX . $tableName;
    }

    protected function readCompleteVerdictFromCache(string $cacheKey): bool
    {
        if ($this->isCacheFailing) {
            throw new RuntimeException('cache down');
        }
        return static::$sharedCompleteVerdicts[$cacheKey] ?? false;
    }

    protected function writeCompleteVerdictToCache(string $cacheKey): void
    {
        if ($this->isCacheFailing) {
            throw new RuntimeException('cache down');
        }
        static::$sharedCompleteVerdicts[$cacheKey] = true;
    }

    protected function deleteCompleteVerdictFromCache(string $cacheKey): void
    {
        unset(static::$sharedCompleteVerdicts[$cacheKey]);
    }
}
