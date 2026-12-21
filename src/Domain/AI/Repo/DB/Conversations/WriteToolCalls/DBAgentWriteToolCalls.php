<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls;

use DDD\Domain\AI\Entities\Conversations\WriteToolCalls\AgentWriteToolCalls;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * @method AgentWriteToolCalls find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBAgentWriteToolCalls extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAgentWriteToolCall::class;

    public const string BASE_ENTITY_SET_CLASS = AgentWriteToolCalls::class;
}
