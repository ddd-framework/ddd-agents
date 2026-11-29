<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\RuntimeSettings;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSetting;
use DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * The agent's runtime settings of ONE environment: the row an operator changes to give every NEW conversation of that
 * environment another model, effort, compaction trigger or switch without a release. One row per environment name
 * ({@see \DDD\Domain\AI\Services\Conversations\AIConversationsService::currentEnvironment()}); an environment without a
 * row, or a row whose values are all empty, changes nothing.
 *
 * The values are read where a conversation row is created and stamped on it
 * ({@see AgentRuntimeSettingsService::applyToNewConversation()}, {@see AgentRuntimeSettingsValues}); a running
 * conversation keeps what it was created with. Every change of a value is recorded as an
 * {@see AgentRuntimeSettingChange}.
 *
 * The table is optional: an application that has not created it runs as without runtime settings.
 *
 * Read and write rights: only a reader of every agent row ({@see DBAgentRuntimeSetting}); the stamp at conversation
 * creation is a system read.
 *
 * @method static AgentRuntimeSettingsService getService()
 * @method static DBAgentRuntimeSetting getRepoClassInstance(string $repoType = null)
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentRuntimeSetting::class)]
#[DatabaseIndex(DatabaseIndex::TYPE_UNIQUE, ['environment'])]
class AgentRuntimeSetting extends Entity
{
    use ChangeHistoryTrait;

    /** @var int The longest stored environment name */
    public const int ENVIRONMENT_MAX_LENGTH = 64;

    /** @var int The longest stored effort name */
    public const int REASONING_EFFORT_MAX_LENGTH = 16;

    /** @var int The longest stored model name */
    public const int MODEL_NAME_MAX_LENGTH = 191;

    /** @var string|null The environment these settings apply to */
    #[NotNull]
    #[Length(max: self::ENVIRONMENT_MAX_LENGTH)]
    public ?string $environment = null;

    /** @var string|null The model a new conversation runs on; empty = the configured agent model */
    #[Length(max: self::MODEL_NAME_MAX_LENGTH)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $defaultModelName = null;

    /** @var string|null The effort a model call is sent with when nothing raises it; empty = the model catalog's effort */
    #[Choice(choices: AgentDecisionModelSettings::REASONING_EFFORTS)]
    #[Length(max: self::REASONING_EFFORT_MAX_LENGTH)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $defaultReasoningEffort = null;

    /** @var string|null The highest effort a model call may be sent with; empty = the model catalog's ceiling */
    #[Choice(choices: AgentDecisionModelSettings::REASONING_EFFORTS)]
    #[Length(max: self::REASONING_EFFORT_MAX_LENGTH)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $reasoningEffortCeiling = null;

    /** @var int|null The working-context size in tokens at which a new conversation compacts; empty = the model's effective context */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $compactionTriggerTokens = null;

    /** @var bool|null true = a new conversation stores the full sent payload and raw response of every model call; empty = its retention settings decide */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?bool $storeRequestSnapshot = null;

    /** @var bool|null false = every decision site is off for a new conversation; empty = the configured site modes apply */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?bool $decisionModelEnabled = null;

    /** @return AgentRuntimeSettingsValues the values of this row */
    public function buildValues(): AgentRuntimeSettingsValues
    {
        $agentRuntimeSettingsValues = new AgentRuntimeSettingsValues();
        foreach (AgentRuntimeSettingsValues::SETTING_PROPERTY_NAMES as $settingPropertyName) {
            $agentRuntimeSettingsValues->$settingPropertyName = $this->$settingPropertyName ?? null;
        }
        return $agentRuntimeSettingsValues;
    }

    /**
     * Takes every value of `$agentRuntimeSettingsValues`, the empty ones included (an empty value puts the setting
     * back to the default).
     *
     * @param AgentRuntimeSettingsValues $agentRuntimeSettingsValues
     * @return void
     */
    public function applyValues(AgentRuntimeSettingsValues $agentRuntimeSettingsValues): void
    {
        foreach (AgentRuntimeSettingsValues::SETTING_PROPERTY_NAMES as $settingPropertyName) {
            $this->$settingPropertyName = $agentRuntimeSettingsValues->$settingPropertyName;
        }
    }
}
