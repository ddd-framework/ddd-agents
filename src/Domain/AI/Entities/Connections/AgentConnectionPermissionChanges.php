<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionPermissionChanges;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionChangesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * A list of {@see AgentConnectionPermissionChange}.
 *
 * @property AgentConnectionPermissionChange[] $elements
 * @method AgentConnectionPermissionChange getByUniqueKey(string $uniqueKey)
 * @method AgentConnectionPermissionChange[] getElements()
 * @method AgentConnectionPermissionChange|null first()
 * @method static AgentConnectionPermissionChangesService getService()
 * @phpstan-consistent-constructor
 */
#[QueryOptions]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionPermissionChanges::class, forceDBEntityModelCreation: true)]
class AgentConnectionPermissionChanges extends EntitySet
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** Pins the service to its folder */
    public const string SERVICE_NAME = AgentConnectionPermissionChangesService::class;
}
