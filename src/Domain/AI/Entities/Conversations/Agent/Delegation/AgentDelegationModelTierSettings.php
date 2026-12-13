<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Delegation;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Libs\Config;
use Throwable;

/**
 * The host's delegation tiers (`config/app/AI/delegation.php`, `AI.delegation.*`): the model of each tier, the default
 * tier of a sub-agent and the fixed start cost of a sub-agent. Read per key with `Config::getSetting()`; an entry with
 * an unknown tier or a blank model name is left out (`app:agent:check-installation` reports it).
 *
 * @phpstan-consistent-constructor
 */
class AgentDelegationModelTierSettings extends ValueObject
{
    public const string SETTING_MODEL_TIERS = 'AI.delegation.modelTiers';

    public const string SETTING_DEFAULT_TIER = 'AI.delegation.defaultTier';

    public const string SETTING_SUB_AGENT_START_SECONDS = 'AI.delegation.subAgentStartSeconds';

    /** The start cost of a sub-agent when the setting names none. */
    public const int DEFAULT_SUB_AGENT_START_SECONDS = 8;

    /** @var string[] the model name of each mapped tier, keyed by tier, in the order of {@see AgentDelegationModelTier::TIERS_FROM_LOWEST} */
    public array $modelNamesByTier = [];

    /** The tier of a sub-agent whose request names none; null = the parent's model. */
    public ?string $defaultTier = null;

    /** The fixed seconds a sub-agent costs before its first step. */
    public int $subAgentStartSeconds = self::DEFAULT_SUB_AGENT_START_SECONDS;

    /** The settings of the current configuration; a setting that cannot be read keeps its default. */
    public static function current(): static
    {
        return static::fromSettingValues(
            static::readSettingValue(self::SETTING_MODEL_TIERS),
            static::readSettingValue(self::SETTING_DEFAULT_TIER),
            static::readSettingValue(self::SETTING_SUB_AGENT_START_SECONDS)
        );
    }

    /** The settings of the raw setting values (pure). */
    public static function fromSettingValues(mixed $modelTiersValue, mixed $defaultTierValue, mixed $subAgentStartSecondsValue): static
    {
        $agentDelegationModelTierSettings = new static();
        $modelTiers = is_array($modelTiersValue) ? $modelTiersValue : [];
        $normalizedModelTiers = [];
        foreach ($modelTiers as $tierName => $modelName) {
            $normalizedTierName = AgentDelegationModelTier::normalizeTierName($tierName);
            if (AgentDelegationModelTier::isKnownTier($normalizedTierName) && is_string($modelName) && trim($modelName) !== '') {
                $normalizedModelTiers[$normalizedTierName] = trim($modelName);
            }
        }
        foreach (AgentDelegationModelTier::TIERS_FROM_LOWEST as $tierName) {
            if (isset($normalizedModelTiers[$tierName])) {
                $agentDelegationModelTierSettings->modelNamesByTier[$tierName] = $normalizedModelTiers[$tierName];
            }
        }
        $defaultTier = AgentDelegationModelTier::normalizeTierName($defaultTierValue);
        $agentDelegationModelTierSettings->defaultTier = AgentDelegationModelTier::isKnownTier($defaultTier) ? $defaultTier : null;
        if (is_numeric($subAgentStartSecondsValue) && (int)$subAgentStartSecondsValue >= 0) {
            $agentDelegationModelTierSettings->subAgentStartSeconds = (int)$subAgentStartSecondsValue;
        }
        return $agentDelegationModelTierSettings;
    }

    /** Whether at least one tier is mapped (without, delegation runs every sub-agent on its parent's model). */
    public function hasMappedTiers(): bool
    {
        return $this->modelNamesByTier !== [];
    }

    /** @return string[] the mapped tiers, the lowest first */
    public function getMappedTierNames(): array
    {
        return array_keys($this->modelNamesByTier);
    }

    /** The model of a tier; null when the tier is not mapped. */
    public function findModelNameOfTier(?string $tierName): ?string
    {
        return $tierName === null ? null : ($this->modelNamesByTier[$tierName] ?? null);
    }

    /** The highest tier mapped to this model; null when no tier names it. */
    public function findTierOfModelName(?string $modelName): ?string
    {
        if ($modelName === null || $modelName === '') {
            return null;
        }
        $foundTierName = null;
        foreach ($this->modelNamesByTier as $tierName => $tierModelName) {
            if ($tierModelName === $modelName) {
                $foundTierName = $tierName;
            }
        }
        return $foundTierName;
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
