<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One free time of the asked length in every calendar considered, computed from their busy periods
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionCalendarFreeSlotsService}). Times in the time zone the
 * slots were computed in.
 */
class AgentConnectionCalendarFreeSlot extends ValueObject
{
    public ?DateTime $startsAt = null;

    public ?DateTime $endsAt = null;

    public static function between(DateTime $startsAt, DateTime $endsAt): static
    {
        $calendarFreeSlot = new static();
        $calendarFreeSlot->startsAt = $startsAt;
        $calendarFreeSlot->endsAt = $endsAt;
        return $calendarFreeSlot;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->startsAt?->format(DateTime::ATOM) ?? '');
    }
}
