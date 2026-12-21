<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Config;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * One period of the chronicle on its calendar (the zone of the setting `AI.chronicle.timezone`, UTC by default): a
 * day, an ISO week (Monday to Sunday), a calendar month or a year, with its bounds in UTC for the queries of an area
 * source. Computed by code, never by the model.
 */
class ChroniclePeriod extends ValueObject
{
    /** @var string The setting that names the chronicle's zone */
    public const string TIMEZONE_SETTING = 'AI.chronicle.timezone';

    /** @var string The zone when the setting names none or an unknown one */
    public const string DEFAULT_TIMEZONE = 'UTC';

    /** @var string One of ChronicleNode::INTERVALS */
    public string $periodType = ChronicleNode::INTERVAL_DAY;

    /** @var string First day, Y-m-d */
    public string $firstDay = '';

    /** @var string Last day (inclusive), Y-m-d */
    public string $lastDay = '';

    /**
     * @return DateTimeZone The chronicle's zone ({@see self::TIMEZONE_SETTING})
     */
    public static function getTimezone(): DateTimeZone
    {
        $timezoneName = Config::getSetting(static::TIMEZONE_SETTING);
        if (is_string($timezoneName) && $timezoneName !== '') {
            try {
                return new DateTimeZone($timezoneName);
            } catch (Throwable) {
                // an unknown zone name: the chronicle runs on UTC rather than not at all
            }
        }
        return new DateTimeZone(static::DEFAULT_TIMEZONE);
    }

    /**
     * @param string $periodType One of ChronicleNode::INTERVALS (anything else is a day)
     * @param string $day A day, Y-m-d
     * @return static The period of the given type that contains the day
     */
    public static function containing(string $periodType, string $day): static
    {
        $timezone = static::getTimezone();
        $dayInZone = new DateTimeImmutable($day . ' 00:00:00', $timezone);
        [$firstDay, $lastDay] = match ($periodType) {
            ChronicleNode::INTERVAL_WEEK => [
                $dayInZone->modify('monday this week'),
                $dayInZone->modify('monday this week')->modify('+6 days'),
            ],
            ChronicleNode::INTERVAL_MONTH => [$dayInZone->modify('first day of this month'), $dayInZone->modify('last day of this month')],
            ChronicleNode::INTERVAL_YEAR => [
                new DateTimeImmutable($dayInZone->format('Y') . '-01-01', $timezone),
                new DateTimeImmutable($dayInZone->format('Y') . '-12-31', $timezone),
            ],
            default => [$dayInZone, $dayInZone],
        };
        $chroniclePeriod = new static();
        $chroniclePeriod->periodType = ChronicleNode::isInterval($periodType) ? $periodType : ChronicleNode::INTERVAL_DAY;
        $chroniclePeriod->firstDay = $firstDay->format('Y-m-d');
        $chroniclePeriod->lastDay = $lastDay->format('Y-m-d');
        return $chroniclePeriod;
    }

    /**
     * @return string Today on the chronicle's calendar, Y-m-d
     */
    public static function today(): string
    {
        return (new DateTimeImmutable('now', static::getTimezone()))->format('Y-m-d');
    }

    /**
     * @return string Yesterday on the chronicle's calendar, Y-m-d
     */
    public static function yesterday(): string
    {
        return (new DateTimeImmutable('now', static::getTimezone()))->modify('-1 day')->format('Y-m-d');
    }

    /**
     * @return static The period of the same type right before this one
     */
    public function previous(): static
    {
        $dayBefore = (new DateTimeImmutable($this->firstDay . ' 00:00:00', static::getTimezone()))->modify('-1 day')->format('Y-m-d');
        return static::containing($this->periodType, $dayBefore);
    }

    /**
     * @return static The period of the same type right after this one
     */
    public function next(): static
    {
        $dayAfter = (new DateTimeImmutable($this->lastDay . ' 00:00:00', static::getTimezone()))->modify('+1 day')->format('Y-m-d');
        return static::containing($this->periodType, $dayAfter);
    }

    public function getFirstDate(): Date
    {
        return Date::fromString($this->firstDay);
    }

    public function getLastDate(): Date
    {
        return Date::fromString($this->lastDay);
    }

    /**
     * @return DateTime Midnight of the first day in the chronicle's zone, in UTC
     */
    public function getStartUtc(): DateTime
    {
        return DateTime::fromTimestamp((new DateTimeImmutable($this->firstDay . ' 00:00:00', static::getTimezone()))->getTimestamp());
    }

    /**
     * @return DateTime Midnight after the last day in the chronicle's zone, in UTC (exclusive bound)
     */
    public function getEndUtcExclusive(): DateTime
    {
        return DateTime::fromTimestamp((new DateTimeImmutable($this->lastDay . ' 00:00:00', static::getTimezone()))->modify('+1 day')->getTimestamp());
    }

    public function countDays(): int
    {
        return (int)(new DateTimeImmutable($this->firstDay))->diff(new DateTimeImmutable($this->lastDay))->days + 1;
    }

    /**
     * @return bool Whether the period is over (its last day is before today on the chronicle's calendar)
     */
    public function isOver(): bool
    {
        return $this->lastDay < static::today();
    }

    /**
     * @param int $days
     * @return bool Whether the period ended within the last days, so "now" values (open items, current statuses)
     *     still speak of it
     */
    public function endedWithinDays(int $days): bool
    {
        $limit = (new DateTimeImmutable('now', static::getTimezone()))->modify('-' . $days . ' days')->format('Y-m-d');
        return $this->lastDay >= $limit;
    }

    /**
     * @return string "2026-11-25 (Wednesday)", "2026-W47 (2026-11-16 – 2026-11-22)", "2026-11", "2026"
     */
    public function describe(): string
    {
        return match ($this->periodType) {
            ChronicleNode::INTERVAL_WEEK => (new DateTimeImmutable($this->firstDay))->format('o-\WW') . ' (' . $this->firstDay . ' – ' . $this->lastDay . ')',
            ChronicleNode::INTERVAL_MONTH => substr($this->firstDay, 0, 7),
            ChronicleNode::INTERVAL_YEAR => substr($this->firstDay, 0, 4),
            default => $this->firstDay . ' (' . (new DateTimeImmutable($this->firstDay))->format('l') . ')',
        };
    }
}
