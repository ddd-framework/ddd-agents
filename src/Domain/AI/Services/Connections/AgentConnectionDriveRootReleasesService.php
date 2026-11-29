<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootReleases;
use DDD\Domain\Base\Services\EntitiesService;

/**
 * Reads and writes of {@see AgentConnectionDriveRootRelease}.
 *
 * @method AgentConnectionDriveRootRelease|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentConnectionDriveRootReleases findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method AgentConnectionDriveRootRelease update(AgentConnectionDriveRootRelease &$entity)
 */
class AgentConnectionDriveRootReleasesService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentConnectionDriveRootRelease::class;
}
