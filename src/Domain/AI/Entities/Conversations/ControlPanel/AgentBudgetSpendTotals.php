<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the message rows of a period booked, in total and for the conversations of schedules
 * ({@see \DDD\Domain\AI\Services\Conversations\ControlPanel\AgentBudgetMetersService}).
 *
 * @phpstan-consistent-constructor
 */
class AgentBudgetSpendTotals extends ValueObject
{
    /** @var float The spend of every counted conversation, in USD */
    public float $spentInUSD = 0.0;

    /** @var float The part of it the conversations of schedules booked, in USD */
    public float $scheduledRunsSpentInUSD = 0.0;
}
