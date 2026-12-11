<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Libs\Config;

/**
 * The settings of the reply-language decision (`config/app/AI/replyLanguage.php`), read per key with
 * `Config::getSetting()`: the application's file (and its stage file), else the package's file, else the defaults
 * below. A host file that leaves a key out keeps the package default.
 *
 * The margin rule ({@see AgentReplyLanguageDecision::isClearWrittenLeaderByMargin()}): a written answer below
 * {@see AgentReplyLanguageDecision::MINIMUM_CONFIDENCE} still decides when its language has at least
 * {@see $minimumWrittenProbabilityWithMargin} and leads the next language of the reported distribution by at least
 * {@see $minimumWrittenMarginOverSecondLanguage}. Two neighbour languages (de/lb, cs/sk) share the mass of a clear
 * answer; the margin tells such a split from a real mix. A margin of 1.0 switches the rule off.
 */
class AgentReplyLanguageSettings extends ValueObject
{
    public const string SETTING_MINIMUM_WRITTEN_PROBABILITY_WITH_MARGIN = 'AI.replyLanguage.minimumWrittenProbabilityWithMargin';

    public const string SETTING_MINIMUM_WRITTEN_MARGIN_OVER_SECOND_LANGUAGE = 'AI.replyLanguage.minimumWrittenMarginOverSecondLanguage';

    public const float DEFAULT_MINIMUM_WRITTEN_PROBABILITY_WITH_MARGIN = 0.8;

    public const float DEFAULT_MINIMUM_WRITTEN_MARGIN_OVER_SECOND_LANGUAGE = 0.5;

    /** @var float The least probability of the written language for the margin rule (0 … 1) */
    public float $minimumWrittenProbabilityWithMargin = self::DEFAULT_MINIMUM_WRITTEN_PROBABILITY_WITH_MARGIN;

    /** @var float The least lead of the written language over the next language (0 … 1) */
    public float $minimumWrittenMarginOverSecondLanguage = self::DEFAULT_MINIMUM_WRITTEN_MARGIN_OVER_SECOND_LANGUAGE;

    /** The settings of the application, key by key; a value outside 0 … 1 or not a number keeps the default. */
    public static function current(): static
    {
        $agentReplyLanguageSettings = new static();
        $agentReplyLanguageSettings->minimumWrittenProbabilityWithMargin = static::readProbability(
            Config::getSetting(static::SETTING_MINIMUM_WRITTEN_PROBABILITY_WITH_MARGIN),
            static::DEFAULT_MINIMUM_WRITTEN_PROBABILITY_WITH_MARGIN
        );
        $agentReplyLanguageSettings->minimumWrittenMarginOverSecondLanguage = static::readProbability(
            Config::getSetting(static::SETTING_MINIMUM_WRITTEN_MARGIN_OVER_SECOND_LANGUAGE),
            static::DEFAULT_MINIMUM_WRITTEN_MARGIN_OVER_SECOND_LANGUAGE
        );
        return $agentReplyLanguageSettings;
    }

    /** The two values as settings (tests, fixtures). */
    public static function forThresholds(float $minimumWrittenProbabilityWithMargin, float $minimumWrittenMarginOverSecondLanguage): static
    {
        $agentReplyLanguageSettings = new static();
        $agentReplyLanguageSettings->minimumWrittenProbabilityWithMargin = $minimumWrittenProbabilityWithMargin;
        $agentReplyLanguageSettings->minimumWrittenMarginOverSecondLanguage = $minimumWrittenMarginOverSecondLanguage;
        return $agentReplyLanguageSettings;
    }

    protected static function readProbability(mixed $settingValue, float $default): float
    {
        if (!is_int($settingValue) && !is_float($settingValue) && !(is_string($settingValue) && is_numeric(trim($settingValue)))) {
            return $default;
        }
        $probability = (float)$settingValue;
        return is_finite($probability) && $probability >= 0.0 && $probability <= 1.0 ? $probability : $default;
    }
}
