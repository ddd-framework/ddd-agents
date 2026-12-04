<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCalls;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * A list of {@see AgentBackgroundToolCall}.
 *
 * @property AgentBackgroundToolCall[] $elements
 * @method AgentBackgroundToolCall getByUniqueKey(string $uniqueKey)
 * @method AgentBackgroundToolCall[] getElements()
 * @method AgentBackgroundToolCall|null first()
 * @method static AgentToolCallBackgroundJobsService getService()
 * @phpstan-consistent-constructor
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentBackgroundToolCalls::class)]
class AgentBackgroundToolCalls extends EntitySet
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** Pins the service to its folder (the flat convention of getService() would miss `Services\Conversations\BackgroundJobs\ToolCalls\…`) */
    public const string SERVICE_NAME = AgentToolCallBackgroundJobsService::class;
}
