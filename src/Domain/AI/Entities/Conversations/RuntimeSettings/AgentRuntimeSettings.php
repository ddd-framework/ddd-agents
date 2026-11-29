<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\RuntimeSettings;

use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSettings;
use DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingsService;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;

/**
 * The runtime settings rows, one per environment ({@see AgentRuntimeSetting}).
 *
 * @property AgentRuntimeSetting[] $elements
 * @method AgentRuntimeSetting[] getElements()
 * @method AgentRuntimeSetting|null first()
 * @method AgentRuntimeSetting|null getByUniqueKey(string $uniqueKey)
 * @method static AgentRuntimeSettingsService getService()
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentRuntimeSettings::class)]
class AgentRuntimeSettings extends EntitySet
{
    public const string SERVICE_NAME = AgentRuntimeSettingsService::class;
}
