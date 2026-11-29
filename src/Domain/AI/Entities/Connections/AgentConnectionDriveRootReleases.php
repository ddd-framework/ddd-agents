<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionDriveRootReleases;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootReleasesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * A list of {@see AgentConnectionDriveRootRelease}.
 *
 * @property AgentConnectionDriveRootRelease[] $elements
 * @method AgentConnectionDriveRootRelease getByUniqueKey(string $uniqueKey)
 * @method AgentConnectionDriveRootRelease[] getElements()
 * @method AgentConnectionDriveRootRelease|null first()
 * @method static AgentConnectionDriveRootReleasesService getService()
 * @phpstan-consistent-constructor
 */
#[QueryOptions]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionDriveRootReleases::class, forceDBEntityModelCreation: true)]
class AgentConnectionDriveRootReleases extends EntitySet
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    public const string SERVICE_NAME = AgentConnectionDriveRootReleasesService::class;

    /** @return int[] the agent spaces of the active releases of one root, each once */
    public function getActiveAgentSpaceIdsOfRoot(int $agentConnectionDriveRootId): array
    {
        $agentSpaceIds = [];
        foreach ($this->getElements() as $agentConnectionDriveRootRelease) {
            if ($agentConnectionDriveRootRelease->agentConnectionDriveRootId === $agentConnectionDriveRootId && $agentConnectionDriveRootRelease->isActive()
                && $agentConnectionDriveRootRelease->agentSpaceId !== null) {
                $agentSpaceIds[$agentConnectionDriveRootRelease->agentSpaceId] = $agentConnectionDriveRootRelease->agentSpaceId;
            }
        }
        return array_values($agentSpaceIds);
    }
}
