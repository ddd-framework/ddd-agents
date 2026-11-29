<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootRelease;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootReleasesService;

/** Finds a release of a root by id among the rows of the in-memory drive releases service (no database) */
class InMemoryAgentConnectionDriveRootReleasesService extends AgentConnectionDriveRootReleasesService
{
    public function __construct(protected InMemoryAgentConnectionDriveReleasesService $inMemoryDriveReleasesService)
    {
    }

    public function find(string|int|null $entityId, bool $useEntityRegistrCache = true): ?AgentConnectionDriveRootRelease
    {
        foreach ($this->inMemoryDriveReleasesService->storedRootReleases as $agentConnectionDriveRootRelease) {
            if ($agentConnectionDriveRootRelease->id === $entityId) {
                return $agentConnectionDriveRootRelease;
            }
        }
        return null;
    }
}
