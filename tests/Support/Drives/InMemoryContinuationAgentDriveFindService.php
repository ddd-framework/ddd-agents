<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Drives;

use DDD\Domain\AI\Services\Drives\AgentDriveFindService;

/** `findFiles` whose short continuations are kept in this object (no cache in the tests) */
class InMemoryContinuationAgentDriveFindService extends AgentDriveFindService
{
    /** @var array<string, string> The kept continuations by cache key */
    public array $storedTextsByKey = [];

    protected function storeContinuationText(string $cacheKey, string $fullContinuation, int $ttlSeconds): bool
    {
        $this->storedTextsByKey[$cacheKey] = $fullContinuation;
        return true;
    }

    protected function findStoredContinuationText(string $cacheKey): ?string
    {
        return $this->storedTextsByKey[$cacheKey] ?? null;
    }
}
