<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\Date;

/**
 * The AI cost of one period of a population, with where it comes from and since when that source holds data: the one
 * cost figure every admin screen shows for a period
 * ({@see \DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelStatisticsService::findPeriodCost()}).
 */
class AgentPeriodCost extends ValueObject
{
    /** @var float|null The cost of the period (USD); null when the source could not be read */
    public ?float $costInUSD = null;

    /** @var string|null {@see AgentControlPanelStatistics::COST_SOURCE_USAGE_LOG} or {@see AgentControlPanelStatistics::COST_SOURCE_MESSAGE_ROWS} */
    public ?string $costSource = null;

    /**
     * @var Date|null The first day the source holds data for (the first booking of the usage log, or the first
     * conversation for the message rows); a period that starts earlier shows only the cost from this day. Null when
     * unknown.
     */
    public ?Date $costDataAvailableFrom = null;

    /**
     * @param float|null $costInUSD
     * @param string|null $costSource
     * @param Date|null $costDataAvailableFrom
     * @return static
     */
    public static function of(?float $costInUSD, ?string $costSource, ?Date $costDataAvailableFrom): static
    {
        $agentPeriodCost = new static();
        $agentPeriodCost->costInUSD = $costInUSD !== null ? round($costInUSD, 6) : null;
        $agentPeriodCost->costSource = $costInUSD !== null ? $costSource : null;
        $agentPeriodCost->costDataAvailableFrom = $costDataAvailableFrom;
        return $agentPeriodCost;
    }
}
