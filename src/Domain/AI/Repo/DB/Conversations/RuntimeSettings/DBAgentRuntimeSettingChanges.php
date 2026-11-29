<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings;

use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingChanges;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;

/**
 * The set repository of {@see AgentRuntimeSettingChanges}.
 *
 * @method AgentRuntimeSettingChanges find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
class DBAgentRuntimeSettingChanges extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAgentRuntimeSettingChange::class;
    public const string BASE_ENTITY_SET_CLASS = AgentRuntimeSettingChanges::class;
}
