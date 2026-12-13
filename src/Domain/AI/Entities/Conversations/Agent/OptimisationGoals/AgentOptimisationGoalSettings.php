<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Libs\Config;
use Throwable;

/**
 * The host's optimisation goals (`config/app/AI/optimisationGoals.php`, `AI.optimisationGoals.*`, per key with
 * `Config::getSetting()`): the default goals of a conversation nobody set goals for, and the defaults each goal picks
 * where code chooses one — the picture quality, the contact-sheet threshold of `viewImages`, the delegation tier of a
 * sub-agent that names none. A map covers goal => value; the most important goal the map covers decides.
 *
 * @phpstan-consistent-constructor
 */
class AgentOptimisationGoalSettings extends ValueObject
{
    public const string SETTING_DEFAULT = 'AI.optimisationGoals.default';

    public const string SETTING_PICTURE_QUALITY = 'AI.optimisationGoals.pictureQuality';

    public const string SETTING_CONTACT_SHEET_ABOVE = 'AI.optimisationGoals.contactSheetAbove';

    public const string SETTING_DELEGATION_DEFAULT_TIER = 'AI.optimisationGoals.delegationDefaultTier';

    public const string SETTING_FAST_MODE = 'AI.optimisationGoals.fastMode';

    public const string SETTING_ONE_HOUR_PROMPT_CACHE = 'AI.optimisationGoals.oneHourPromptCache';

    /** The goals of a conversation nobody set goals for; empty = none (no fact, today's behaviour). */
    public AgentOptimisationGoals $defaultGoals;

    /** @var string[] the picture quality of the picture tools per goal (`low`, `medium`, `high`), when the call names none */
    public array $pictureQualityByGoal = [];

    /** @var int[] `viewImages` shows more pictures than this as one contact sheet, per goal */
    public array $contactSheetAboveByGoal = [];

    /** @var string[] the delegation tier of a sub-agent whose request names none, per goal */
    public array $delegationDefaultTierByGoal = [];

    /** @var bool[] whether a call asks for the provider's fast tier (billed above list price), per goal; a goal left out: as without goals */
    public array $fastModeByGoal = [];

    /** @var bool[] whether a turn that offers `delegate` may write the one-hour prompt cache, per goal; a goal left out: as without goals */
    public array $oneHourPromptCacheByGoal = [];

    public function __construct()
    {
        parent::__construct();
        $this->defaultGoals = new AgentOptimisationGoals();
    }

    /** The settings of the current configuration; a setting that cannot be read keeps its default. */
    public static function current(): static
    {
        return static::fromSettingValues(
            static::readSettingValue(self::SETTING_DEFAULT),
            static::readSettingValue(self::SETTING_PICTURE_QUALITY),
            static::readSettingValue(self::SETTING_CONTACT_SHEET_ABOVE),
            static::readSettingValue(self::SETTING_DELEGATION_DEFAULT_TIER)
        )->withSwitchValues(
            static::readSettingValue(self::SETTING_FAST_MODE),
            static::readSettingValue(self::SETTING_ONE_HOUR_PROMPT_CACHE)
        );
    }

    /** These settings with the switch maps of the raw values (pure); an entry of an unknown goal or no bool is left out. */
    public function withSwitchValues(mixed $fastModeValue, mixed $oneHourPromptCacheValue): static
    {
        $this->fastModeByGoal = static::readBoolMap($fastModeValue);
        $this->oneHourPromptCacheByGoal = static::readBoolMap($oneHourPromptCacheValue);
        return $this;
    }

    /** @return bool[] goal => bool of a raw map */
    protected static function readBoolMap(mixed $mapValue): array
    {
        $boolsByGoal = [];
        foreach (is_array($mapValue) ? $mapValue : [] as $goal => $value) {
            $normalizedGoal = AgentOptimisationGoal::normalizeGoalName($goal);
            if ($normalizedGoal !== null && is_bool($value)) {
                $boolsByGoal[$normalizedGoal] = $value;
            }
        }
        return $boolsByGoal;
    }

    /** The settings of the raw values (pure); a map entry of an unknown goal or of no usable value is left out. */
    public static function fromSettingValues(mixed $defaultValue, mixed $pictureQualityValue, mixed $contactSheetAboveValue, mixed $delegationDefaultTierValue): static
    {
        $agentOptimisationGoalSettings = new static();
        $agentOptimisationGoalSettings->defaultGoals = AgentOptimisationGoals::fromList($defaultValue);
        foreach (is_array($pictureQualityValue) ? $pictureQualityValue : [] as $goal => $quality) {
            $normalizedGoal = AgentOptimisationGoal::normalizeGoalName($goal);
            if ($normalizedGoal !== null && is_string($quality) && trim($quality) !== '') {
                $agentOptimisationGoalSettings->pictureQualityByGoal[$normalizedGoal] = strtolower(trim($quality));
            }
        }
        foreach (is_array($contactSheetAboveValue) ? $contactSheetAboveValue : [] as $goal => $contactSheetAbove) {
            $normalizedGoal = AgentOptimisationGoal::normalizeGoalName($goal);
            if ($normalizedGoal !== null && is_numeric($contactSheetAbove) && (int)$contactSheetAbove >= 1) {
                $agentOptimisationGoalSettings->contactSheetAboveByGoal[$normalizedGoal] = (int)$contactSheetAbove;
            }
        }
        foreach (is_array($delegationDefaultTierValue) ? $delegationDefaultTierValue : [] as $goal => $tier) {
            $normalizedGoal = AgentOptimisationGoal::normalizeGoalName($goal);
            if ($normalizedGoal !== null && is_string($tier) && trim($tier) !== '') {
                $agentOptimisationGoalSettings->delegationDefaultTierByGoal[$normalizedGoal] = strtoupper(trim($tier));
            }
        }
        return $agentOptimisationGoalSettings;
    }

    protected static function readSettingValue(string $settingPath): mixed
    {
        try {
            return Config::getSetting($settingPath);
        } catch (Throwable) {
            return null;
        }
    }
}
