<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\RuntimeSettings;

use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSettingChange;
use DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingChangesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * One change of one runtime setting ({@see AgentRuntimeSetting}): which setting of which environment went from which
 * value to which, and which account changed it. The moment is the row's creation time. Written by
 * {@see \DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingsService::updateSettings()}, one row per
 * changed setting; never changed or deleted afterwards.
 *
 * The table is optional, like the settings table.
 *
 * @method static AgentRuntimeSettingChangesService getService()
 * @method static DBAgentRuntimeSettingChange getRepoClassInstance(string $repoType = null)
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentRuntimeSettingChange::class)]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['environment', 'id'])]
class AgentRuntimeSettingChange extends Entity
{
    use ChangeHistoryTrait;

    /** @var int The longest stored setting name */
    public const int SETTING_NAME_MAX_LENGTH = 64;

    /** @var int The longest stored value; a longer one is cut */
    public const int VALUE_MAX_LENGTH = 191;

    /** @var string|null The environment whose setting changed */
    #[NotNull]
    #[Length(max: AgentRuntimeSetting::ENVIRONMENT_MAX_LENGTH)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $environment = null;

    /** @var string|null The setting that changed: a property of {@see AgentRuntimeSettingsValues} */
    #[NotNull]
    #[Choice(choices: AgentRuntimeSettingsValues::SETTING_PROPERTY_NAMES)]
    #[Length(max: self::SETTING_NAME_MAX_LENGTH)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $settingName = null;

    /** @var string|null The value before the change as text; empty = the setting was not set */
    #[Length(max: self::VALUE_MAX_LENGTH)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $oldValue = null;

    /** @var string|null The value after the change as text; empty = the setting was put back to the default */
    #[Length(max: self::VALUE_MAX_LENGTH)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $newValue = null;

    /** @var int|null The id of the account that changed the setting; empty for a change without a signed-in account */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $changedByAccountId = null;

    /**
     * The record of one changed setting.
     *
     * @param string $environment
     * @param string $settingName one of {@see AgentRuntimeSettingsValues::SETTING_PROPERTY_NAMES}
     * @param string|null $oldValue
     * @param string|null $newValue
     * @param int|null $changedByAccountId
     * @return static
     */
    public static function forChangedSetting(string $environment, string $settingName, ?string $oldValue, ?string $newValue, ?int $changedByAccountId): static
    {
        $agentRuntimeSettingChange = static::newInstance();
        $agentRuntimeSettingChange->environment = $environment;
        $agentRuntimeSettingChange->settingName = $settingName;
        $agentRuntimeSettingChange->oldValue = $oldValue === null ? null : mb_substr($oldValue, 0, static::VALUE_MAX_LENGTH);
        $agentRuntimeSettingChange->newValue = $newValue === null ? null : mb_substr($newValue, 0, static::VALUE_MAX_LENGTH);
        $agentRuntimeSettingChange->changedByAccountId = $changedByAccountId;
        return $agentRuntimeSettingChange;
    }
}
