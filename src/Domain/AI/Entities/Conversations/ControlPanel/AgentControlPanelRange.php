<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use Throwable;

/**
 * The period an admin read of the control panel covers: an inclusive range of days and the two moments its
 * aggregations run between (the first day's start, the last day's end).
 *
 * @phpstan-consistent-constructor
 */
class AgentControlPanelRange extends ValueObject
{
    /** @var int The days a range covers when no day is named */
    public const int DEFAULT_DAYS = 30;

    /** @var int The longest range a read accepts */
    public const int MAX_DAYS = 366;

    /** @var Date The first day (inclusive) */
    public Date $fromDay;

    /** @var Date The last day (inclusive) */
    public Date $toDay;

    /** @var DateTime The start of the first day */
    public DateTime $from;

    /** @var DateTime The end of the last day */
    public DateTime $to;

    /**
     * The range of two optional days (`YYYY-MM-DD`): without both the last `$defaultDays` days up to today, a single
     * one completes the other side.
     *
     * @param string|null $fromDay
     * @param string|null $toDay
     * @param int $defaultDays
     * @return static
     * @throws BadRequestException for a day that cannot be read, a first day after the last, or a range longer than
     *                             {@see self::MAX_DAYS}
     */
    public static function forDays(?string $fromDay, ?string $toDay, int $defaultDays = self::DEFAULT_DAYS): static
    {
        $fromDay = $fromDay !== null ? trim($fromDay) : '';
        $toDay = $toDay !== null ? trim($toDay) : '';
        try {
            $rangeToDay = $toDay !== '' ? Date::fromString($toDay) : new Date('today');
            $rangeFromDay = $fromDay !== ''
                ? Date::fromString($fromDay)
                : ($rangeToDay instanceof Date ? (clone $rangeToDay)->modify('-' . max(0, $defaultDays - 1) . ' days') : false);
        } catch (Throwable) {
            throw new BadRequestException('`from` and `to` must be days in the form YYYY-MM-DD.');
        }
        if (!$rangeFromDay instanceof Date || !$rangeToDay instanceof Date) {
            throw new BadRequestException('`from` and `to` must be days in the form YYYY-MM-DD.');
        }
        if ($rangeFromDay > $rangeToDay) {
            throw new BadRequestException('`from` must not be after `to`.');
        }
        if ((int)$rangeFromDay->diff($rangeToDay)->days >= static::MAX_DAYS) {
            throw new BadRequestException('The range must not be longer than ' . static::MAX_DAYS . ' days.');
        }
        $agentControlPanelRange = new static();
        $agentControlPanelRange->fromDay = $rangeFromDay;
        $agentControlPanelRange->toDay = $rangeToDay;
        $agentControlPanelRange->from = new DateTime($rangeFromDay->format('Y-m-d') . ' 00:00:00');
        $agentControlPanelRange->to = new DateTime($rangeToDay->format('Y-m-d') . ' 23:59:59');
        return $agentControlPanelRange;
    }

    /**
     * The start of the day `$days - 1` days before the last day: the start of a rolling window of `$days` days that
     * ends with the range.
     *
     * @param int $days
     * @return DateTime
     */
    public function getStartOfWindowEndingWithRange(int $days): DateTime
    {
        return (new DateTime($this->toDay->format('Y-m-d') . ' 00:00:00'))->modify('-' . max(0, $days - 1) . ' days');
    }

    /**
     * The range of the same number of days that ends the day before this one starts: what a figure of this range is
     * compared with.
     *
     * @return static
     */
    public function buildPrecedingRange(): static
    {
        $dayCount = (int)$this->fromDay->diff($this->toDay)->days + 1;
        $precedingToDay = (clone $this->fromDay)->modify('-1 day');
        $precedingFromDay = (clone $precedingToDay)->modify('-' . ($dayCount - 1) . ' days');
        $precedingRange = new static();
        $precedingRange->fromDay = $precedingFromDay;
        $precedingRange->toDay = $precedingToDay;
        $precedingRange->from = new DateTime($precedingFromDay->format('Y-m-d') . ' 00:00:00');
        $precedingRange->to = new DateTime($precedingToDay->format('Y-m-d') . ' 23:59:59');
        return $precedingRange;
    }
}
