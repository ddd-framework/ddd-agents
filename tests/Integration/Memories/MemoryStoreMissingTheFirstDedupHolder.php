<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Memories;

use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoryStoreService;
use Doctrine\DBAL\Connection;

/** The store whose first lookup of the current duplicate misses it, as when another writer stores it right after. */
class MemoryStoreMissingTheFirstDedupHolder extends AgentMemoryStoreService
{
    public int $holderLookupCount = 0;

    protected function findCurrentHolderOfDedupKey(Connection $connection, array $memoryRow): ?int
    {
        $this->holderLookupCount++;
        return $this->holderLookupCount === 1 ? null : parent::findCurrentHolderOfDedupKey($connection, $memoryRow);
    }
}
