<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\RuntimeSettings;

use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSettingChanges;
use DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingChangesService;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;

/**
 * Changes of runtime settings ({@see AgentRuntimeSettingChange}), in the order they were read (the newest first).
 *
 * @property AgentRuntimeSettingChange[] $elements
 * @method AgentRuntimeSettingChange[] getElements()
 * @method AgentRuntimeSettingChange|null first()
 * @method AgentRuntimeSettingChange|null getByUniqueKey(string $uniqueKey)
 * @method static AgentRuntimeSettingChangesService getService()
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentRuntimeSettingChanges::class)]
class AgentRuntimeSettingChanges extends EntitySet
{
    public const string SERVICE_NAME = AgentRuntimeSettingChangesService::class;
}
