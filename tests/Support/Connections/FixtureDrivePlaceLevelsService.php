<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoots;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Services\Connections\AgentConnectionDrivePlaceLevelsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;

/**
 * The place levels without a database or a provider: the roots are `$fixtureRoots`, the connection's FILES level is
 * `$fixtureConnectionFilesLevel`, the column exists while `$isColumnPresent`, the item chains are
 * {@see FixtureChainDriveScopeService::$chainsByItemId}, rule roots stand for `$ruleItemIdsByKind`; a stored level is
 * recorded, not written.
 */
class FixtureDrivePlaceLevelsService extends AgentConnectionDrivePlaceLevelsService
{
    /** @var AgentConnectionDriveRoot[] */
    public array $fixtureRoots = [];

    public string $fixtureConnectionFilesLevel = AgentConnectionPermission::LEVEL_SEND_BY_RULE;

    public bool $isColumnPresent = true;

    /** @var array<string, string[]> rule kind => item ids */
    public array $ruleItemIdsByKind = [];

    /** @var array<int, string|null> root id => the level stored */
    public array $storedLevelsByRootId = [];

    public FixtureChainDriveScopeService $fixtureChainDriveScopeService;

    public function __construct()
    {
        $this->fixtureChainDriveScopeService = new FixtureChainDriveScopeService();
    }

    public function arePlaceFilesLevelsAvailable(): bool
    {
        return $this->isColumnPresent;
    }

    public function findConnectionFilesLevel(AgentConnection $agentConnection): string
    {
        return $this->fixtureConnectionFilesLevel;
    }

    protected function findRootsOfConnection(AgentConnection $agentConnection): AgentConnectionDriveRoots
    {
        $agentConnectionDriveRoots = new AgentConnectionDriveRoots();
        foreach ($this->fixtureRoots as $agentConnectionDriveRoot) {
            $agentConnectionDriveRoots->add($agentConnectionDriveRoot);
        }
        return $agentConnectionDriveRoots;
    }

    protected function findItemIdsOfRoot(AgentConnection $agentConnection, AgentConnectionDriveRoot $agentConnectionDriveRoot): array
    {
        if ($agentConnectionDriveRoot->itemId === null) {
            return $this->ruleItemIdsByKind[(string)$agentConnectionDriveRoot->rootKind] ?? [];
        }
        return parent::findItemIdsOfRoot($agentConnection, $agentConnectionDriveRoot);
    }

    protected function getDriveScopeService(): AgentConnectionDriveScopeService
    {
        return $this->fixtureChainDriveScopeService;
    }

    protected function storeFilesLevelOfPlace(AgentConnectionDriveRoot $agentConnectionDriveRoot): void
    {
        $this->storedLevelsByRootId[(int)$agentConnectionDriveRoot->id] = $agentConnectionDriveRoot->filesLevel;
    }
}
