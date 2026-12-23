<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A cost cap an operator can pick with one click: the estimate (the top of its range when there is one) plus a share,
 * rounded up to the cent.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalRunCapPreset extends ValueObject
{
    /** @var int The share added to the estimate, in percent (e.g. 10, 25, 50) */
    public int $percentAboveEstimate = 0;

    /** @var float The cap in USD */
    public float $capInUSD = 0.0;

    /** The preset `$percentAboveEstimate` % above `$baseInUSD`, rounded up to the cent. */
    public static function abovePercent(float $baseInUSD, int $percentAboveEstimate): static
    {
        $agentEvalRunCapPreset = new static();
        $agentEvalRunCapPreset->percentAboveEstimate = $percentAboveEstimate;
        $agentEvalRunCapPreset->capInUSD = ceil(round(max(0.0, $baseInUSD) * (100 + $percentAboveEstimate), 6)) / 100;
        return $agentEvalRunCapPreset;
    }

    /** The preset at exactly `$capInUSD` (the highest cap allowed), its share above `$baseInUSD` rounded down. */
    public static function atCap(float $baseInUSD, float $capInUSD): static
    {
        $agentEvalRunCapPreset = new static();
        $agentEvalRunCapPreset->capInUSD = round($capInUSD, 2);
        $agentEvalRunCapPreset->percentAboveEstimate = $baseInUSD > 0.0 ? max(0, (int)floor(round(($capInUSD / $baseInUSD - 1) * 100, 6))) : 0;
        return $agentEvalRunCapPreset;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->percentAboveEstimate);
    }
}
