<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings;

use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettings;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * The set repository of {@see AgentRuntimeSettings}.
 *
 * @method AgentRuntimeSettings find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBAgentRuntimeSettings extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAgentRuntimeSetting::class;
    public const string BASE_ENTITY_SET_CLASS = AgentRuntimeSettings::class;
}
