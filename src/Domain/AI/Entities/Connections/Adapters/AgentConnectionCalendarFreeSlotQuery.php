<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DateTimeZone;
use Throwable;

/**
 * What free slots are asked for: the range, the length, the day window (wall-clock times in the time zone) and whether
 * weekend days count. Read by {@see \DDD\Domain\AI\Services\Connections\AgentConnectionCalendarFreeSlotsService}.
 */
class AgentConnectionCalendarFreeSlotQuery extends ValueObject
{
    /** @var string The day window's start when none is named */
    public const string DEFAULT_DAY_START_TIME = '08:00';

    /** @var string The day window's end when none is named */
    public const string DEFAULT_DAY_END_TIME = '18:00';

    /** @var int The most slots one answer proposes */
    public const int MAX_SLOTS = 12;

    public ?DateTime $fromTime = null;

    public ?DateTime $toTime = null;

    /** @var int The length of a slot in minutes */
    public int $durationMinutes = 60;

    /** @var string The earliest start of a slot on a day, `HH:MM` in {@see $timeZone} */
    public string $dayStartTime = self::DEFAULT_DAY_START_TIME;

    /** @var string The latest end of a slot on a day, `HH:MM` in {@see $timeZone} */
    public string $dayEndTime = self::DEFAULT_DAY_END_TIME;

    /** @var string The time zone the day window and the slots are in (e.g. Europe/Berlin) */
    public string $timeZone = 'UTC';

    /** @var bool Saturdays and Sundays count as days */
    public bool $includeWeekends = false;

    /** @var int The most slots to propose (at most {@see MAX_SLOTS}) */
    public int $maximumSlots = self::MAX_SLOTS;

    /** The time zone, UTC when its name is unknown */
    public function getDateTimeZone(): DateTimeZone
    {
        try {
            return new DateTimeZone($this->timeZone);
        } catch (Throwable) {
            return new DateTimeZone('UTC');
        }
    }

    /** Minutes after midnight of an `HH:MM` time; null when it is none */
    public static function readMinutesOfDay(string $wallClockTime): ?int
    {
        if (preg_match('/^([01]?\d|2[0-4]):([0-5]\d)$/', trim($wallClockTime), $timeMatch) !== 1) {
            return null;
        }
        $minutesOfDay = (int)$timeMatch[1] * 60 + (int)$timeMatch[2];
        return $minutesOfDay <= 24 * 60 ? $minutesOfDay : null;
    }
}
