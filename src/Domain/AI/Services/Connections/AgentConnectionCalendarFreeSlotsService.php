<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriod;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriods;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarFreeSlot;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarFreeSlotQuery;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarFreeSlots;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DateTimeZone;

/**
 * Free slots of a length from busy periods (`findFreeSlots` of `agent.connections.calendar`): pure computation, no
 * provider call, so the model never does interval arithmetic. The busy periods of every calendar considered are merged;
 * a slot lies inside the day window of its day (wall-clock times in the query's time zone, so a change of daylight
 * saving time keeps 08:00 at 08:00), inside the range and outside every busy period. Slots start on a quarter hour;
 * a long free gap holds several, one length apart (at least half an hour). An all-day busy period blocks its whole
 * day. Spread over the days: the first slot of every day comes before the second slot of any day, then the earliest
 * first, at most {@see AgentConnectionCalendarFreeSlotQuery::MAX_SLOTS}.
 */
class AgentConnectionCalendarFreeSlotsService
{
    /** @var int Slots start on this grid (minutes) */
    public const int SLOT_GRID_MINUTES = 15;

    /** @var int The shortest step between two slots of one gap (minutes) */
    public const int MINIMUM_SLOT_STEP_MINUTES = 30;

    /** @var int The shortest and the longest slot (minutes) */
    public const int MINIMUM_DURATION_MINUTES = 5;

    public const int MAXIMUM_DURATION_MINUTES = 24 * 60;

    /** @var int The most days one query walks when `operationLimits.calendarFreeSlotsMaxDays` is not set */
    public const int MAXIMUM_DAYS = 62;

    /** The most days one query walks: `AI.agentConnections.operationLimits.calendarFreeSlotsMaxDays` */
    public function getMaximumDays(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::CALENDAR_FREE_SLOTS_MAX_DAYS, static::MAXIMUM_DAYS);
    }

    /** @throws AgentConnectionRefusedException */
    public function findFreeSlots(AgentConnectionBusyPeriods $busyPeriods, AgentConnectionCalendarFreeSlotQuery $freeSlotQuery): AgentConnectionCalendarFreeSlots
    {
        $this->requireValidQuery($freeSlotQuery);
        $timeZone = $freeSlotQuery->getDateTimeZone();
        $rangeStart = $freeSlotQuery->fromTime->getTimestamp();
        $rangeEnd = $freeSlotQuery->toTime->getTimestamp();
        $durationSeconds = $freeSlotQuery->durationMinutes * 60;
        $dayStartMinutes = (int)AgentConnectionCalendarFreeSlotQuery::readMinutesOfDay($freeSlotQuery->dayStartTime);
        $dayEndMinutes = (int)AgentConnectionCalendarFreeSlotQuery::readMinutesOfDay($freeSlotQuery->dayEndTime);
        $busyIntervals = $this->buildMergedIntervals($busyPeriods);

        $slotStartsByDay = [];
        $day = DateTime::fromTimestamp($rangeStart)->setTimezone($timeZone)->setTime(0, 0);
        $maximumDays = $this->getMaximumDays();
        for ($dayNumber = 0; $dayNumber < $maximumDays && $day->getTimestamp() < $rangeEnd; $dayNumber++) {
            $isWeekendDay = (int)$day->format('N') >= 6;
            if ($freeSlotQuery->includeWeekends || !$isWeekendDay) {
                $windowStart = max($rangeStart, $this->atMinutesOfDay($day, $dayStartMinutes)->getTimestamp());
                $windowEnd = min($rangeEnd, $this->atMinutesOfDay($day, $dayEndMinutes)->getTimestamp());
                $daySlotStarts = $windowEnd - $windowStart >= $durationSeconds ? $this->findSlotStartsInWindow($windowStart, $windowEnd, $busyIntervals, $durationSeconds) : [];
                if ($daySlotStarts !== []) {
                    $slotStartsByDay[] = $daySlotStarts;
                }
            }
            $day = (clone $day)->modify('+1 day')->setTime(0, 0);
        }

        $pickedSlotStarts = $this->pickSpreadOverDays($slotStartsByDay, max(1, min(AgentConnectionCalendarFreeSlotQuery::MAX_SLOTS, $freeSlotQuery->maximumSlots)));
        $freeSlots = new AgentConnectionCalendarFreeSlots();
        foreach ($pickedSlotStarts as $slotStart) {
            $freeSlot = AgentConnectionCalendarFreeSlot::between(
                DateTime::fromTimestamp($slotStart)->setTimezone($timeZone),
                DateTime::fromTimestamp($slotStart + $durationSeconds)->setTimezone($timeZone)
            );
            $freeSlots->add($freeSlot);
        }
        return $freeSlots;
    }

    /**
     * The busy periods merged across calendars (overlapping and touching periods become one), earliest first; the
     * calendar of a merged period is empty. A period without a start or an end is left out.
     */
    public function mergeBusyPeriods(AgentConnectionBusyPeriods $busyPeriods, ?DateTimeZone $timeZone = null): AgentConnectionBusyPeriods
    {
        $mergedBusyPeriods = new AgentConnectionBusyPeriods();
        foreach ($this->buildMergedIntervals($busyPeriods) as [$intervalStart, $intervalEnd]) {
            $mergedBusyPeriod = new AgentConnectionBusyPeriod();
            $mergedBusyPeriod->startsAt = DateTime::fromTimestamp($intervalStart);
            $mergedBusyPeriod->endsAt = DateTime::fromTimestamp($intervalEnd);
            if ($timeZone !== null) {
                $mergedBusyPeriod->startsAt->setTimezone($timeZone);
                $mergedBusyPeriod->endsAt->setTimezone($timeZone);
            }
            $mergedBusyPeriods->add($mergedBusyPeriod);
        }
        return $mergedBusyPeriods;
    }

    /** @throws AgentConnectionRefusedException */
    protected function requireValidQuery(AgentConnectionCalendarFreeSlotQuery $freeSlotQuery): void
    {
        if ($freeSlotQuery->fromTime === null || $freeSlotQuery->toTime === null || $freeSlotQuery->toTime->getTimestamp() <= $freeSlotQuery->fromTime->getTimestamp()) {
            throw new AgentConnectionRefusedException('Free slots need a range whose end lies after its start.');
        }
        if ($freeSlotQuery->durationMinutes < static::MINIMUM_DURATION_MINUTES || $freeSlotQuery->durationMinutes > static::MAXIMUM_DURATION_MINUTES) {
            throw new AgentConnectionRefusedException(sprintf('A slot lasts between %d minutes and 24 hours.', static::MINIMUM_DURATION_MINUTES));
        }
        $dayStartMinutes = AgentConnectionCalendarFreeSlotQuery::readMinutesOfDay($freeSlotQuery->dayStartTime);
        $dayEndMinutes = AgentConnectionCalendarFreeSlotQuery::readMinutesOfDay($freeSlotQuery->dayEndTime);
        if ($dayStartMinutes === null || $dayEndMinutes === null || $dayEndMinutes <= $dayStartMinutes) {
            throw new AgentConnectionRefusedException('The day window needs two times HH:MM, the end after the start (e.g. 08:00 and 18:00).');
        }
    }

    /**
     * Busy periods as `[start, end]` unix intervals, merged and sorted.
     *
     * @return array<int, array{0: int, 1: int}>
     */
    protected function buildMergedIntervals(AgentConnectionBusyPeriods $busyPeriods): array
    {
        $intervals = [];
        foreach ($busyPeriods->getElements() as $busyPeriod) {
            if ($busyPeriod->startsAt === null || $busyPeriod->endsAt === null || $busyPeriod->endsAt <= $busyPeriod->startsAt) {
                continue;
            }
            $intervals[] = [$busyPeriod->startsAt->getTimestamp(), $busyPeriod->endsAt->getTimestamp()];
        }
        usort($intervals, static fn(array $first, array $second): int => $first[0] <=> $second[0]);
        $mergedIntervals = [];
        foreach ($intervals as $interval) {
            $lastIndex = count($mergedIntervals) - 1;
            if ($lastIndex >= 0 && $interval[0] <= $mergedIntervals[$lastIndex][1]) {
                $mergedIntervals[$lastIndex][1] = max($mergedIntervals[$lastIndex][1], $interval[1]);
                continue;
            }
            $mergedIntervals[] = $interval;
        }
        return $mergedIntervals;
    }

    /** The wall-clock time of a day in the day's time zone (24:00 = the next midnight) */
    protected function atMinutesOfDay(DateTime $day, int $minutesOfDay): DateTime
    {
        $time = clone $day;
        if ($minutesOfDay >= 24 * 60) {
            return $time->modify('+1 day')->setTime(0, 0);
        }
        return $time->setTime(intdiv($minutesOfDay, 60), $minutesOfDay % 60);
    }

    /**
     * The slot starts of one day window: every free gap between the busy intervals holds slots from its first quarter
     * hour on, one step apart, each ending inside the gap.
     *
     * @param array<int, array{0: int, 1: int}> $busyIntervals merged, sorted
     * @return int[]
     */
    protected function findSlotStartsInWindow(int $windowStart, int $windowEnd, array $busyIntervals, int $durationSeconds): array
    {
        $slotStarts = [];
        $gapStart = $windowStart;
        foreach ($busyIntervals as [$busyStart, $busyEnd]) {
            if ($busyEnd <= $gapStart) {
                continue;
            }
            if ($busyStart >= $windowEnd) {
                break;
            }
            array_push($slotStarts, ...$this->findSlotStartsInGap($gapStart, min($busyStart, $windowEnd), $durationSeconds));
            $gapStart = max($gapStart, $busyEnd);
        }
        array_push($slotStarts, ...$this->findSlotStartsInGap($gapStart, $windowEnd, $durationSeconds));
        return $slotStarts;
    }

    /** @return int[] */
    protected function findSlotStartsInGap(int $gapStart, int $gapEnd, int $durationSeconds): array
    {
        $gridSeconds = static::SLOT_GRID_MINUTES * 60;
        $stepSeconds = max(static::MINIMUM_SLOT_STEP_MINUTES * 60, (int)(ceil($durationSeconds / $gridSeconds) * $gridSeconds));
        $slotStarts = [];
        for ($slotStart = (int)(ceil($gapStart / $gridSeconds) * $gridSeconds); $slotStart + $durationSeconds <= $gapEnd; $slotStart += $stepSeconds) {
            $slotStarts[] = $slotStart;
        }
        return $slotStarts;
    }

    /**
     * Round by round over the days (the first slot of each day, then the second …) until `$maximumSlots`, then the
     * earliest first.
     *
     * @param array<int, int[]> $slotStartsByDay
     * @return int[]
     */
    protected function pickSpreadOverDays(array $slotStartsByDay, int $maximumSlots): array
    {
        $pickedSlotStarts = [];
        for ($round = 0; count($pickedSlotStarts) < $maximumSlots; $round++) {
            $pickedInRound = false;
            foreach ($slotStartsByDay as $daySlotStarts) {
                if (!isset($daySlotStarts[$round]) || count($pickedSlotStarts) >= $maximumSlots) {
                    continue;
                }
                $pickedSlotStarts[] = $daySlotStarts[$round];
                $pickedInRound = true;
            }
            if (!$pickedInRound) {
                break;
            }
        }
        sort($pickedSlotStarts);
        return $pickedSlotStarts;
    }
}
