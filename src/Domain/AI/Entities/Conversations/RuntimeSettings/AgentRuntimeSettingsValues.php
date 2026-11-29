<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\RuntimeSettings;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReasoningEffortCatalogEfforts;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReasoningEffortLimits;
use DDD\Domain\AI\Entities\Conversations\Messages\CompactionSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * The values of the agent's runtime settings: what an operator may change for every NEW conversation of one
 * environment without a release. Every value is nullable; null = the package's or the configuration's default applies,
 * exactly as without runtime settings.
 *
 * One class in three places: the values an update sends, the values of the stored row
 * ({@see AgentRuntimeSetting::buildValues()}) and the STAMP a conversation carries on its run settings
 * ({@see RunSettings::$runtimeSettingsStamp}). The stamp is written once, where the conversation row is created; no
 * turn reads the settings table. A delegation child carries its parent's stamp.
 *
 * What a value does to a new conversation ({@see self::applyToConversation()}), each only where the conversation holds
 * no value of its own (a model picked for the start, a purpose's context budget, a switch an admin or an evaluation
 * set):
 * - {@see self::$defaultModelName}: the conversation's model;
 * - {@see self::$compactionTriggerTokens}: the working-context size at which the conversation compacts;
 * - {@see self::$storeRequestSnapshot} true: every model call stores its full sent payload and raw response;
 * - {@see self::$decisionModelEnabled} false: the kill switch of the decision sites.
 * The two efforts are not copied anywhere: the effort resolver reads them from the stamp
 * ({@see self::resolveEffortsForConversation()}).
 *
 * @phpstan-consistent-constructor
 */
class AgentRuntimeSettingsValues extends ValueObject
{
    /** @var string[] The properties that hold a setting, in display order */
    public const array SETTING_PROPERTY_NAMES = [
        'defaultModelName',
        'defaultReasoningEffort',
        'reasoningEffortCeiling',
        'compactionTriggerTokens',
        'storeRequestSnapshot',
        'decisionModelEnabled',
    ];

    /** @var int The smallest compaction trigger an operator may set: below it the fixed part of a request alone starts a compaction */
    public const int MIN_COMPACTION_TRIGGER_TOKENS = 8000;

    /** @var int The largest compaction trigger an operator may set */
    public const int MAX_COMPACTION_TRIGGER_TOKENS = 2000000;

    /** @var string|null The model a new conversation runs on (a name of the model catalog); null = the configured agent model */
    public ?string $defaultModelName = null;

    /** @var string|null The effort a model call is sent with when nothing raises it; null = the model catalog's effort */
    #[Choice(choices: AgentDecisionModelSettings::REASONING_EFFORTS)]
    public ?string $defaultReasoningEffort = null;

    /** @var string|null The highest effort a model call may be sent with; null = the model catalog's ceiling */
    #[Choice(choices: AgentDecisionModelSettings::REASONING_EFFORTS)]
    public ?string $reasoningEffortCeiling = null;

    /**
     * @var int|null The working-context size in tokens at which a conversation compacts
     * ({@see CompactionSettings::$triggerTokens}); null = the model's effective context
     */
    public ?int $compactionTriggerTokens = null;

    /**
     * @var bool|null true = every model call of a new conversation stores its full sent payload and the raw response
     * ({@see RunSettings::$storeRequestSnapshot}); null or false = the conversation's retention settings decide
     */
    public ?bool $storeRequestSnapshot = null;

    /**
     * @var bool|null false = every decision site is off for a new conversation ({@see RunSettings::$decisionModelOff});
     * null or true = the configured site modes apply (true switches on no site the configuration has off)
     */
    public ?bool $decisionModelEnabled = null;

    /** Whether no value is set: such a set of values changes nothing and is never stamped. */
    public function isEmpty(): bool
    {
        foreach (static::SETTING_PROPERTY_NAMES as $settingPropertyName) {
            if ($this->$settingPropertyName !== null) {
                return false;
            }
        }
        return true;
    }

    /**
     * The value of one setting as the text an audit row stores; null for a value that is not set.
     *
     * @param string $settingPropertyName one of {@see self::SETTING_PROPERTY_NAMES}
     * @return string|null
     */
    public function getValueAsText(string $settingPropertyName): ?string
    {
        if (!in_array($settingPropertyName, static::SETTING_PROPERTY_NAMES, true)) {
            return null;
        }
        $value = $this->$settingPropertyName;
        if ($value === null) {
            return null;
        }
        return is_bool($value) ? ($value ? 'true' : 'false') : (string)$value;
    }

    /**
     * Stamps these values on a conversation that is being created and applies what a conversation holds itself. A
     * value the conversation already carries is kept: the stamp never replaces a model that was picked, a trigger a
     * purpose or an operator set, or a switch of the run settings that is not null. Changes the object only; the
     * caller persists the returned columns of a conversation that is already stored.
     *
     * @param AIConversation $conversation
     * @param bool $appliesDefaultModel false for a delegation child: its model is its parent's, as without runtime
     *                                  settings
     * @return string[] the properties of the conversation that changed (`runSettings`, `aiModelNameOverride`,
     *                  `compactionSettings`); empty when nothing changed
     */
    public function applyToConversation(AIConversation $conversation, bool $appliesDefaultModel = true): array
    {
        if ($this->isEmpty()) {
            return [];
        }
        $changedPropertyNames = [];
        $runSettings = isset($conversation->runSettings) ? $conversation->runSettings : RunSettings::newInstance();
        $runSettingsChanged = false;
        if (!$this->hasSameValuesAs($runSettings->runtimeSettingsStamp)) {
            $runSettings->runtimeSettingsStamp = $this->buildCopy();
            $runSettingsChanged = true;
        }
        if ($this->storeRequestSnapshot === true && $runSettings->storeRequestSnapshot === null) {
            $runSettings->storeRequestSnapshot = true;
            $runSettingsChanged = true;
        }
        if ($this->decisionModelEnabled === false && $runSettings->decisionModelOff === null) {
            $runSettings->decisionModelOff = true;
            $runSettingsChanged = true;
        }
        if ($runSettingsChanged) {
            $conversation->runSettings = $runSettings;
            $changedPropertyNames[] = 'runSettings';
        }
        $modelNameOfConversation = $conversation->aiModelNameOverride ?? null;
        if ($appliesDefaultModel && $this->defaultModelName !== null && ($modelNameOfConversation === null || $modelNameOfConversation === '')) {
            $conversation->aiModelNameOverride = $this->defaultModelName;
            $changedPropertyNames[] = 'aiModelNameOverride';
        }
        if ($this->compactionTriggerTokens !== null) {
            $compactionSettings = isset($conversation->compactionSettings) ? $conversation->compactionSettings : null;
            if ($compactionSettings === null || $compactionSettings->triggerTokens === null) {
                $compactionSettings ??= new CompactionSettings();
                $compactionSettings->triggerTokens = $this->compactionTriggerTokens;
                $conversation->compactionSettings = $compactionSettings;
                $changedPropertyNames[] = 'compactionSettings';
            }
        }
        return $changedPropertyNames;
    }

    /**
     * The configured effort and the ceiling the effort resolver works with for `$conversation`: the stamped default
     * and the stamped ceiling where the conversation carries them, else the model catalog's. A stamped ceiling never
     * lifts the catalog's (a model is not sent an effort above what its catalog entry allows). A conversation with a
     * fixed effort (a measurement setting, {@see RunSettings::$fixedReasoningEffort}) keeps the catalog's efforts: its
     * effort was named for this conversation and is not lowered by a default of all conversations.
     *
     * @param AIConversation $conversation
     * @param AgentReasoningEffortCatalogEfforts $catalogEfforts the efforts the model catalog declares
     * @return AgentReasoningEffortCatalogEfforts `$catalogEfforts` itself when the conversation carries no stamped effort
     */
    public static function resolveEffortsForConversation(AIConversation $conversation, AgentReasoningEffortCatalogEfforts $catalogEfforts): AgentReasoningEffortCatalogEfforts
    {
        $stamp = static::findStampOfConversation($conversation);
        if ($stamp === null || !$stamp->hasStampedEffort() || AgentReasoningEffortLimits::readFixedEffort($conversation) !== null) {
            return $catalogEfforts;
        }
        $stampedDefaultEffort = AgentDecisionModelSettings::canonicalReasoningEffort($stamp->defaultReasoningEffort);
        $stampedCeilingEffort = AgentDecisionModelSettings::canonicalReasoningEffort($stamp->reasoningEffortCeiling);
        $ceilingEffort = $catalogEfforts->ceilingEffort;
        if ($stampedCeilingEffort !== null) {
            $ceilingEffort = AgentReasoningEffortLimits::clampTo($stampedCeilingEffort, $catalogEfforts->ceilingEffort);
        }
        return AgentReasoningEffortCatalogEfforts::forConfiguredAndCeiling($stampedDefaultEffort ?? $catalogEfforts->configuredEffort, $ceilingEffort);
    }

    /**
     * The effort a model call of `$conversation` is sent with when the effort resolver decided none (the effort site
     * is off, or the conversation works without an owner turn and declares no effort): without a stamp nothing is
     * sent and the model catalog's effort applies, as before. With a stamped default that default is sent; with a
     * stamped ceiling below the catalog's effort the ceiling is sent.
     *
     * @param AIConversation $conversation
     * @param AgentReasoningEffortLimits $agentReasoningEffortLimits the limits built with {@see self::resolveEffortsForConversation()}
     * @return string|null null = nothing is sent
     */
    public static function resolveEffortSentInPlaceOfTheCatalogEffort(AIConversation $conversation, AgentReasoningEffortLimits $agentReasoningEffortLimits): ?string
    {
        $stamp = static::findStampOfConversation($conversation);
        if ($stamp === null || !$stamp->hasStampedEffort() || $agentReasoningEffortLimits->fixedEffort !== null || $agentReasoningEffortLimits->configuredEffort === null) {
            return null;
        }
        $clampedEffort = AgentReasoningEffortLimits::clampTo($agentReasoningEffortLimits->configuredEffort, $agentReasoningEffortLimits->ceilingEffort);
        if (AgentDecisionModelSettings::canonicalReasoningEffort($stamp->defaultReasoningEffort) !== null) {
            return $clampedEffort;
        }
        return $clampedEffort !== $agentReasoningEffortLimits->configuredEffort ? $clampedEffort : null;
    }

    /**
     * The stamp `$conversation` carries on its run settings; null for a conversation created without runtime settings.
     *
     * @param AIConversation $conversation
     * @return AgentRuntimeSettingsValues|null
     */
    public static function findStampOfConversation(AIConversation $conversation): ?AgentRuntimeSettingsValues
    {
        return isset($conversation->runSettings) ? ($conversation->runSettings->runtimeSettingsStamp ?? null) : null;
    }

    /** Whether the stamp names a default effort or a ceiling the effort resolver knows. */
    public function hasStampedEffort(): bool
    {
        return AgentDecisionModelSettings::canonicalReasoningEffort($this->defaultReasoningEffort) !== null
            || AgentDecisionModelSettings::canonicalReasoningEffort($this->reasoningEffortCeiling) !== null;
    }

    /**
     * Whether `$otherValues` holds the same value for every setting.
     *
     * @param AgentRuntimeSettingsValues|null $otherValues
     * @return bool false for null
     */
    public function hasSameValuesAs(?AgentRuntimeSettingsValues $otherValues): bool
    {
        if ($otherValues === null) {
            return false;
        }
        foreach (static::SETTING_PROPERTY_NAMES as $settingPropertyName) {
            if ($this->$settingPropertyName !== $otherValues->$settingPropertyName) {
                return false;
            }
        }
        return true;
    }

    /** @return static a set of values of its own with the same values (a stamp never shares its object with the cache) */
    public function buildCopy(): static
    {
        $copiedValues = new static();
        foreach (static::SETTING_PROPERTY_NAMES as $settingPropertyName) {
            $copiedValues->$settingPropertyName = $this->$settingPropertyName;
        }
        return $copiedValues;
    }
}
