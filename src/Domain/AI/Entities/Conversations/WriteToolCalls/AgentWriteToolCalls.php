<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\WriteToolCalls;

use DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls\DBAgentWriteToolCalls;
use DDD\Domain\AI\Services\Conversations\WriteToolCalls\AgentWriteToolCallsService;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * Rows of the audit of writing tool calls.
 *
 * @property AgentWriteToolCall[] $elements
 * @method AgentWriteToolCall getByUniqueKey(string $uniqueKey)
 * @method AgentWriteToolCall|null first()
 * @method AgentWriteToolCall[] getElements()
 * @method static AgentWriteToolCallsService getService()
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentWriteToolCalls::class)]
#[QueryOptions]
class AgentWriteToolCalls extends EntitySet
{
    use QueryOptionsTrait;

    public const string SERVICE_NAME = AgentWriteToolCallsService::class;
}
