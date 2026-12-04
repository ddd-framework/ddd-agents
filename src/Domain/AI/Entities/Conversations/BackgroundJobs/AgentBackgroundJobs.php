<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs;

use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobs;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * A list of {@see AgentBackgroundJob}.
 *
 * @property AgentBackgroundJob[] $elements
 * @method AgentBackgroundJob getByUniqueKey(string $uniqueKey)
 * @method AgentBackgroundJob[] getElements()
 * @method AgentBackgroundJob|null first()
 * @method static AgentBackgroundJobsService getService()
 * @phpstan-consistent-constructor
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentBackgroundJobs::class)]
class AgentBackgroundJobs extends EntitySet
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** Pins the service to its folder (the flat convention of getService() would miss `Services\Conversations\BackgroundJobs\…`) */
    public const string SERVICE_NAME = AgentBackgroundJobsService::class;
}
