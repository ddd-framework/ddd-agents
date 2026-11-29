<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One figure of the inspect metrics with the figure of the period before.
 */
class AgentInspectMetric extends ValueObject
{
    /** @var float|null The figure of the period; null when it cannot be told (no row to compute it from) */
    public ?float $value = null;

    /** @var float|null The figure of the period of equal length right before; null without such a period or figure */
    public ?float $previousValue = null;

    /**
     * @param float|null $value
     * @param float|null $previousValue
     * @return static
     */
    public static function of(?float $value, ?float $previousValue): static
    {
        $agentInspectMetric = new static();
        $agentInspectMetric->value = $value;
        $agentInspectMetric->previousValue = $previousValue;
        return $agentInspectMetric;
    }
}
