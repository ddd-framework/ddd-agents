<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootsService;

/** Finds a root by id among the rows of the in-memory drive releases service (no database) */
class InMemoryAgentConnectionDriveRootsService extends AgentConnectionDriveRootsService
{
    public function __construct(protected InMemoryAgentConnectionDriveReleasesService $inMemoryDriveReleasesService)
    {
    }

    public function find(string|int|null $entityId, bool $useEntityRegistrCache = true): ?AgentConnectionDriveRoot
    {
        foreach ($this->inMemoryDriveReleasesService->storedRoots as $agentConnectionDriveRoot) {
            if ($agentConnectionDriveRoot->id === $entityId) {
                return $agentConnectionDriveRoot;
            }
        }
        return null;
    }
}
