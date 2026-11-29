<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\ControlPanel\Dtos;

use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingChanges;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingsValues;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The runtime settings of the current environment as a settings screen shows them: the stored values, what applies
 * where a value is empty, what may be chosen, and the newest changes.
 */
class AdminAgentRuntimeSettingsGetResponseDto extends RestResponseDto
{
    /** @var string The environment the settings apply to: the name conversations of this process are stamped with */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $environment = '';

    /**
     * @var string|null The environment in the application's words (which installation and database the process
     * works on); equal to {@see self::$environment} when the application says nothing more. A client shows this one
     * where it is present.
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $environmentLabel = null;

    /** @var AgentRuntimeSettingsValues The stored values; an empty value = the default applies */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentRuntimeSettingsValues $settings;

    /** @var AgentRuntimeSettingsValues What applies to a new conversation where a stored value is empty: the package's and the configuration's defaults */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentRuntimeSettingsValues $effectiveDefaults;

    /** @var string[] The model names that may be chosen as the default model, the best first */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $selectableModelNames = [];

    /** @var string[] The efforts that may be chosen, the lowest first */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $selectableReasoningEfforts = [];

    /** @var int The smallest compaction trigger that may be stored, in tokens */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $minCompactionTriggerTokens = AgentRuntimeSettingsValues::MIN_COMPACTION_TRIGGER_TOKENS;

    /** @var int The largest compaction trigger that may be stored, in tokens */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $maxCompactionTriggerTokens = AgentRuntimeSettingsValues::MAX_COMPACTION_TRIGGER_TOKENS;

    /**
     * @var int|null After how many days the stored request payloads are removed, as the application names it. Shown
     * only: the removal is a scheduled command with its own option, not a setting. Null = the application names none
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $requestSnapshotRetentionDays = null;

    /** @var bool False when this installation has no runtime settings table: the settings are shown empty and cannot be stored */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isSettingsTableAvailable = true;

    /** @var AgentRuntimeSettingChanges The newest changes of the settings, the newest first */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentRuntimeSettingChanges $recentChanges;
}
