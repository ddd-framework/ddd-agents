<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\ControlPanel\Dtos;

use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingsValues;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The runtime settings to store for the current environment. All six settings are stored as sent: a setting that is
 * omitted or null is put back to its default.
 */
class AdminAgentRuntimeSettingsPostRequestDto extends RequestDto
{
    /** @var string|null The model a new conversation runs on; null = the configured agent model */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $defaultModelName = null;

    /** @var string|null The effort a model call is sent with when nothing raises it (`low`, `medium`, `high`); null = the model catalog's */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $defaultReasoningEffort = null;

    /** @var string|null The highest effort a model call may be sent with (`low`, `medium`, `high`); null = the model catalog's */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $reasoningEffortCeiling = null;

    /** @var int|null The working-context size in tokens at which a new conversation compacts; null = the model's effective context */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $compactionTriggerTokens = null;

    /** @var bool|null true = new conversations store the full payload of every model call; null or false = their retention settings decide */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $storeRequestSnapshot = null;

    /** @var bool|null false = the decision sites are off for new conversations; null or true = the configured site modes apply */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $decisionModelEnabled = null;

    /** @return AgentRuntimeSettingsValues the sent values; an empty text counts as not set */
    public function buildValues(): AgentRuntimeSettingsValues
    {
        $agentRuntimeSettingsValues = new AgentRuntimeSettingsValues();
        foreach (AgentRuntimeSettingsValues::SETTING_PROPERTY_NAMES as $settingPropertyName) {
            $value = $this->$settingPropertyName;
            if (is_string($value)) {
                $value = trim($value);
                $value = $value === '' ? null : $value;
            }
            $agentRuntimeSettingsValues->$settingPropertyName = $value;
        }
        return $agentRuntimeSettingsValues;
    }
}
