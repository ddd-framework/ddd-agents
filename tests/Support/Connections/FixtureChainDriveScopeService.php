<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;

/** The chain of an item (the item and the folders above it) from a fixture; the asked items are recorded */
class FixtureChainDriveScopeService extends AgentConnectionDriveScopeService
{
    /** @var array<string, string[]> item id => the item and its folders, nearest first */
    public array $chainsByItemId = [];

    /** @var string[] */
    public array $askedItemIds = [];

    public function findItemAndAncestorIds(DriveAgentConnectionAdapter $driveAdapter, string $itemId): array
    {
        $this->askedItemIds[] = $itemId;
        return $this->chainsByItemId[$itemId] ?? [$itemId];
    }
}
