<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionMailSignatureVersions;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignatureVersionsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * A list of {@see AgentConnectionMailSignatureVersion}. Since 0.41.0.
 *
 * @property AgentConnectionMailSignatureVersion[] $elements
 * @method AgentConnectionMailSignatureVersion getByUniqueKey(string $uniqueKey)
 * @method AgentConnectionMailSignatureVersion[] getElements()
 * @method AgentConnectionMailSignatureVersion|null first()
 * @method static AgentConnectionMailSignatureVersionsService getService()
 * @phpstan-consistent-constructor
 */
#[QueryOptions]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionMailSignatureVersions::class, forceDBEntityModelCreation: true)]
class AgentConnectionMailSignatureVersions extends EntitySet
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** Pins the service to its folder (the flat convention of getService() would miss `Services\Connections\…`) */
    public const string SERVICE_NAME = AgentConnectionMailSignatureVersionsService::class;
}
