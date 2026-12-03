<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\StepConfirmations;

use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmations;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * A list of {@see AgentStepConfirmation}.
 *
 * @property AgentStepConfirmation[] $elements
 * @method AgentStepConfirmation getByUniqueKey(string $uniqueKey)
 * @method AgentStepConfirmation[] getElements()
 * @method AgentStepConfirmation|null first()
 * @method static AgentStepConfirmationsService getService()
 * @phpstan-consistent-constructor
 */
#[QueryOptions]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentStepConfirmations::class, forceDBEntityModelCreation: true)]
class AgentStepConfirmations extends EntitySet
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** Pins the service to its folder (the flat convention of getService() would miss `Services\Conversations\Agent\…`) */
    public const string SERVICE_NAME = AgentStepConfirmationsService::class;
}
