<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionChangesService;

/** The permission history without a database: every entry lands in `$recordedChanges` with an id */
class InMemoryPermissionChangesService extends AgentConnectionPermissionChangesService
{
    /** @var AgentConnectionPermissionChange[] */
    public array $recordedChanges = [];

    public function hasTable(): bool
    {
        return true;
    }

    public function recordApplicationCeilingChanges(): int
    {
        return 0;
    }

    public function findLatest(int $agentConnectionId, string $kind, ?string $capability = null, ?int $agentSpaceId = null, ?\DDD\Infrastructure\Base\DateTime\DateTime $since = null): ?AgentConnectionPermissionChange
    {
        $latestChange = null;
        foreach ($this->recordedChanges as $permissionChange) {
            if ($permissionChange->agentConnectionId === $agentConnectionId && $permissionChange->kind === $kind
                && ($capability === null || $permissionChange->capability === $capability)
                && ($agentSpaceId === null || $permissionChange->agentSpaceId === $agentSpaceId)) {
                $latestChange = $permissionChange;
            }
        }
        return $latestChange;
    }

    public function markReverted(AgentConnectionPermissionChange $permissionChange): void
    {
        $permissionChange->revertedAt = new \DDD\Infrastructure\Base\DateTime\DateTime();
    }

    /** The entries of one kind */
    public function findRecordedOfKind(string $kind): array
    {
        return array_values(array_filter($this->recordedChanges, static fn(AgentConnectionPermissionChange $permissionChange): bool => $permissionChange->kind === $kind));
    }

    protected function persist(AgentConnectionPermissionChange $permissionChange): ?AgentConnectionPermissionChange
    {
        $permissionChange->id = count($this->recordedChanges) + 1;
        $this->recordedChanges[] = $permissionChange;
        return $permissionChange;
    }
}
