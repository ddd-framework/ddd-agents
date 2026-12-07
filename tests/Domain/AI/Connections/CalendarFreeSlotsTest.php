<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriod;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriods;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarFreeSlotQuery;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarFreeSlots;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionCalendarFreeSlotsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The free slots of `findFreeSlots`: computed from merged busy periods inside the day window of the owner's time zone,
 * on a quarter-hour grid, spread over the days, at most twelve.
 */
class CalendarFreeSlotsTest extends UnitTestCase
{
    public function testAFreeDayHoldsSlotsFromTheWindowStartOneLengthApart(): void
    {
        $freeSlots = $this->findFreeSlots([], '2026-12-08T00:00:00+01:00', '2026-12-09T00:00:00+01:00', 60, 'Europe/Berlin');

        self::assertSame(
            ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00'],
            $this->formatStarts($freeSlots, 'H:i')
        );
        self::assertSame('2026-12-08T08:00:00+01:00', $freeSlots->first()?->startsAt?->format(DATE_ATOM), 'a slot carries the owner\'s offset');
        self::assertSame('2026-12-08T09:00:00+01:00', $freeSlots->first()?->endsAt?->format(DATE_ATOM));
    }

    public function testOverlappingBusyPeriodsOfSeveralCalendarsAreMergedAndSlotsStartOnTheQuarterHour(): void
    {
        $freeSlots = $this->findFreeSlots(
            [
                ['primary', '2026-12-08T08:00:00+01:00', '2026-12-08T10:10:00+01:00'],
                ['sophie@example.com', '2026-12-08T09:30:00+01:00', '2026-12-08T12:00:00+01:00'],
                ['primary', '2026-12-08T12:00:00+01:00', '2026-12-08T12:30:00+01:00'],
                ['sophie@example.com', '2026-12-08T14:05:00+01:00', '2026-12-08T18:00:00+01:00'],
            ],
            '2026-12-08T00:00:00+01:00',
            '2026-12-09T00:00:00+01:00',
            45,
            'Europe/Berlin'
        );

        self::assertSame(['12:30', '13:15'], $this->formatStarts($freeSlots, 'H:i'), 'busy 08:00-12:30 merged, a 45-minute slot steps by 45 minutes, 14:00 would end after the 14:05 meeting');

        $mergedBusyPeriods = (new AgentConnectionCalendarFreeSlotsService())->mergeBusyPeriods($this->buildBusyPeriods([
            ['primary', '2026-12-08T08:00:00+01:00', '2026-12-08T10:10:00+01:00'],
            ['sophie@example.com', '2026-12-08T09:30:00+01:00', '2026-12-08T12:00:00+01:00'],
            ['primary', '2026-12-08T12:00:00+01:00', '2026-12-08T12:30:00+01:00'],
        ]), new \DateTimeZone('Europe/Berlin'));
        self::assertCount(1, $mergedBusyPeriods->getElements(), 'touching periods are one');
        self::assertSame(['2026-12-08T08:00:00+01:00', '2026-12-08T12:30:00+01:00'], [$mergedBusyPeriods->first()?->startsAt?->format(DATE_ATOM), $mergedBusyPeriods->first()?->endsAt?->format(DATE_ATOM)]);
    }

    public function testAnAllDayBusyPeriodBlocksItsDayAndWeekendsAreSkippedUnlessAsked(): void
    {
        $busyPeriods = [['primary', '2026-12-09T00:00:00+01:00', '2026-12-10T00:00:00+01:00']];
        // Tuesday 8 December 2026 to Monday 14 December; Wednesday busy all day, Saturday and Sunday are weekend
        $freeSlots = $this->findFreeSlots($busyPeriods, '2026-12-08T00:00:00+01:00', '2026-12-15T00:00:00+01:00', 60, 'Europe/Berlin');
        self::assertSame(['2026-12-08', '2026-12-10', '2026-12-11', '2026-12-14'], array_values(array_unique($this->formatStarts($freeSlots, 'Y-m-d'))));
        self::assertCount(AgentConnectionCalendarFreeSlotQuery::MAX_SLOTS, $freeSlots->getElements());
        self::assertSame(['08:00', '09:00', '10:00'], array_slice($this->formatStarts($freeSlots, 'H:i'), 0, 3), 'spread: the first three slots of each of the four days');

        $withWeekends = $this->findFreeSlots($busyPeriods, '2026-12-08T00:00:00+01:00', '2026-12-15T00:00:00+01:00', 60, 'Europe/Berlin', includeWeekends: true);
        self::assertContains('2026-12-12', $this->formatStarts($withWeekends, 'Y-m-d'));
    }

    public function testTheDayWindowAndTheRangeCutTheSlots(): void
    {
        $freeSlots = $this->findFreeSlots([], '2026-12-08T15:20:00+01:00', '2026-12-09T10:00:00+01:00', 30, 'Europe/Berlin', '09:00', '17:00');

        self::assertSame(
            ['2026-12-08 15:30', '2026-12-08 16:00', '2026-12-08 16:30', '2026-12-09 09:00', '2026-12-09 09:30'],
            $this->formatStarts($freeSlots, 'Y-m-d H:i')
        );
    }

    public function testTheWindowIsTheOwnersWallClockAcrossADaylightSavingChangeAndInAnotherZone(): void
    {
        // Sunday 25 October 2026 Berlin leaves summer time; Monday's 08:00 is 07:00 UTC, Friday's was 06:00 UTC
        $freeSlots = $this->findFreeSlots([], '2026-10-23T00:00:00+02:00', '2026-10-27T00:00:00+01:00', 600, 'Europe/Berlin');
        self::assertSame(['2026-10-23T08:00:00+02:00', '2026-10-26T08:00:00+01:00'], $this->formatStarts($freeSlots, DATE_ATOM));

        $newYorkSlots = $this->findFreeSlots([['primary', '2026-12-08T13:00:00+00:00', '2026-12-08T15:00:00+00:00']], '2026-12-08T00:00:00-05:00', '2026-12-09T00:00:00-05:00', 60, 'America/New_York', '08:00', '12:00');
        self::assertSame(['10:00', '11:00'], $this->formatStarts($newYorkSlots, 'H:i'), 'busy 08:00-10:00 New York time');
    }

    public function testAnInvalidQueryIsRefused(): void
    {
        foreach ([
            ['2026-12-08T10:00:00+01:00', '2026-12-08T09:00:00+01:00', 60, '08:00', '18:00'],
            ['2026-12-08T00:00:00+01:00', '2026-12-09T00:00:00+01:00', 2, '08:00', '18:00'],
            ['2026-12-08T00:00:00+01:00', '2026-12-09T00:00:00+01:00', 60, '18:00', '08:00'],
            ['2026-12-08T00:00:00+01:00', '2026-12-09T00:00:00+01:00', 60, '8am', '18:00'],
        ] as [$fromTime, $toTime, $durationMinutes, $dayStartTime, $dayEndTime]) {
            try {
                $this->findFreeSlots([], $fromTime, $toTime, $durationMinutes, 'Europe/Berlin', $dayStartTime, $dayEndTime);
                self::fail("refused: $fromTime $toTime $durationMinutes $dayStartTime $dayEndTime");
            } catch (AgentConnectionRefusedException) {
                self::assertTrue(true);
            }
        }
    }

    public function testNoGapLongEnoughGivesNoSlot(): void
    {
        $freeSlots = $this->findFreeSlots([['primary', '2026-12-08T08:30:00+01:00', '2026-12-08T18:00:00+01:00']], '2026-12-08T00:00:00+01:00', '2026-12-09T00:00:00+01:00', 45, 'Europe/Berlin');
        self::assertSame([], $freeSlots->getElements());
    }

    /** @param array<int, array{0: string, 1: string, 2: string}> $busyPeriodRows calendar, start, end */
    protected function findFreeSlots(
        array $busyPeriodRows,
        string $fromTime,
        string $toTime,
        int $durationMinutes,
        string $timeZone,
        string $dayStartTime = '08:00',
        string $dayEndTime = '18:00',
        bool $includeWeekends = false
    ): AgentConnectionCalendarFreeSlots {
        $freeSlotQuery = AgentConnectionCalendarFreeSlotQuery::newInstance();
        $freeSlotQuery->fromTime = DateTime::fromString($fromTime);
        $freeSlotQuery->toTime = DateTime::fromString($toTime);
        $freeSlotQuery->durationMinutes = $durationMinutes;
        $freeSlotQuery->timeZone = $timeZone;
        $freeSlotQuery->dayStartTime = $dayStartTime;
        $freeSlotQuery->dayEndTime = $dayEndTime;
        $freeSlotQuery->includeWeekends = $includeWeekends;
        return (new AgentConnectionCalendarFreeSlotsService())->findFreeSlots($this->buildBusyPeriods($busyPeriodRows), $freeSlotQuery);
    }

    /** @param array<int, array{0: string, 1: string, 2: string}> $busyPeriodRows */
    protected function buildBusyPeriods(array $busyPeriodRows): AgentConnectionBusyPeriods
    {
        $busyPeriods = new AgentConnectionBusyPeriods();
        foreach ($busyPeriodRows as [$calendarId, $startsAt, $endsAt]) {
            $busyPeriod = new AgentConnectionBusyPeriod();
            $busyPeriod->calendarId = $calendarId;
            $busyPeriod->startsAt = DateTime::fromString($startsAt);
            $busyPeriod->endsAt = DateTime::fromString($endsAt);
            $busyPeriods->add($busyPeriod);
        }
        return $busyPeriods;
    }

    /** @return string[] */
    protected function formatStarts(AgentConnectionCalendarFreeSlots $freeSlots, string $format): array
    {
        $formattedStarts = [];
        foreach ($freeSlots->getElements() as $freeSlot) {
            $formattedStarts[] = (string)$freeSlot->startsAt?->format($format);
        }
        return $formattedStarts;
    }
}
