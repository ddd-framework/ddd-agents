<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionMailSignatures;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignaturesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * A list of {@see AgentConnectionMailSignature}. Since 0.43.0.
 *
 * @property AgentConnectionMailSignature[] $elements
 * @method AgentConnectionMailSignature getByUniqueKey(string $uniqueKey)
 * @method AgentConnectionMailSignature[] getElements()
 * @method AgentConnectionMailSignature|null first()
 * @method static AgentConnectionMailSignaturesService getService()
 * @phpstan-consistent-constructor
 */
#[QueryOptions]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionMailSignatures::class, forceDBEntityModelCreation: true)]
class AgentConnectionMailSignatures extends EntitySet
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** Pins the service to its folder (the flat convention of getService() would miss `Services\Connections\…`) */
    public const string SERVICE_NAME = AgentConnectionMailSignaturesService::class;
}
