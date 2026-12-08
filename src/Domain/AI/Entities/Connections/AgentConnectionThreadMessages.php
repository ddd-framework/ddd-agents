<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadMessages;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessagesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * A list of {@see AgentConnectionThreadMessage}.
 *
 * @property AgentConnectionThreadMessage[] $elements
 * @method AgentConnectionThreadMessage getByUniqueKey(string $uniqueKey)
 * @method AgentConnectionThreadMessage[] getElements()
 * @method AgentConnectionThreadMessage|null first()
 * @method static AgentConnectionThreadMessagesService getService()
 * @phpstan-consistent-constructor
 */
#[QueryOptions]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionThreadMessages::class, forceDBEntityModelCreation: true)]
class AgentConnectionThreadMessages extends EntitySet
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    public const string SERVICE_NAME = AgentConnectionThreadMessagesService::class;
}
