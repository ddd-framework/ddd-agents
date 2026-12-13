<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Delegation;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The model tiers a sub-agent may run on: the host maps each tier to a model of its own list
 * (`AI.delegation.modelTiers`, {@see AgentDelegationModelTierSettings}); the model names a tier, never a model. A child
 * never runs above its parent's tier.
 *
 * @phpstan-consistent-constructor
 */
class AgentDelegationModelTier extends ValueObject
{
    /** The cheapest and fastest tier: execution of a clear, complete specification. */
    public const string FAST = 'FAST';

    /** The middle tier. */
    public const string BALANCED = 'BALANCED';

    /** The top tier: judgement-heavy work. */
    public const string STRONG = 'STRONG';

    /** @var string[] the tiers from the lowest to the highest */
    public const array TIERS_FROM_LOWEST = [self::FAST, self::BALANCED, self::STRONG];

    /** The tier name as written by the model or a config (trimmed, upper case); null for a blank or non-string value. */
    public static function normalizeTierName(mixed $tierName): ?string
    {
        if (!is_string($tierName) || trim($tierName) === '') {
            return null;
        }
        return strtoupper(trim($tierName));
    }

    /** Whether the name is one of {@see TIERS_FROM_LOWEST}. */
    public static function isKnownTier(?string $tierName): bool
    {
        return $tierName !== null && in_array($tierName, self::TIERS_FROM_LOWEST, true);
    }

    /** The rank of a known tier (0 = the lowest); null for an unknown name. */
    public static function findRankOfTier(?string $tierName): ?int
    {
        $rank = $tierName === null ? false : array_search($tierName, self::TIERS_FROM_LOWEST, true);
        return $rank === false ? null : (int)$rank;
    }
}
