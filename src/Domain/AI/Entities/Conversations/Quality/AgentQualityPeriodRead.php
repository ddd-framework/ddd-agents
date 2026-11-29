<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Quality;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The read of the counted figures of one period: the figures, and the parts whose read failed (their figures stay
 * null).
 *
 * @phpstan-consistent-constructor
 */
class AgentQualityPeriodRead extends ValueObject
{
    /** @var AgentQualityPeriodFigures The figures of the period */
    public AgentQualityPeriodFigures $figures;

    /** @var string[] The parts that could not be read (the name of each read); empty = everything was read */
    public array $unavailableParts = [];
}
