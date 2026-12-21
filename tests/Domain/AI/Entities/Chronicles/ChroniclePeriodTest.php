<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The periods of the chronicle: an ISO week runs Monday to Sunday, a month and a year are calendar periods, previous
 * and next keep the interval, the bounds in UTC follow the zone of `AI.chronicle.timezone`.
 */
class ChroniclePeriodTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testAWeekRunsFromMondayToSundayOfTheDay(): void
    {
        $chroniclePeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_WEEK, '2026-11-25');
        self::assertSame('2026-11-23', $chroniclePeriod->firstDay);
        self::assertSame('2026-11-29', $chroniclePeriod->lastDay);
        self::assertSame(7, $chroniclePeriod->countDays());
        self::assertSame('2026-W48 (2026-11-23 – 2026-11-29)', $chroniclePeriod->describe());
    }

    public function testMonthAndYearAreCalendarPeriodsAndPreviousAndNextKeepTheInterval(): void
    {
        $monthPeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_MONTH, '2026-02-14');
        self::assertSame(['2026-02-01', '2026-02-28'], [$monthPeriod->firstDay, $monthPeriod->lastDay]);
        self::assertSame(['2026-01-01', '2026-01-31'], [$monthPeriod->previous()->firstDay, $monthPeriod->previous()->lastDay]);
        self::assertSame('2026-03-01', $monthPeriod->next()->firstDay);
        $yearPeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_YEAR, '2026-07-01');
        self::assertSame(['2026-01-01', '2026-12-31'], [$yearPeriod->firstDay, $yearPeriod->lastDay]);
        self::assertSame('2025', $yearPeriod->previous()->describe());
    }

    public function testAnUnknownIntervalIsADay(): void
    {
        $chroniclePeriod = ChroniclePeriod::containing('FORTNIGHT', '2026-11-25');
        self::assertSame(ChronicleNode::INTERVAL_DAY, $chroniclePeriod->periodType);
        self::assertSame('2026-11-25', $chroniclePeriod->lastDay);
    }

    public function testTheUtcBoundsFollowTheConfiguredZoneAndAnUnknownZoneFallsBackToUtc(): void
    {
        Config::overrideSettingForTest(ChroniclePeriod::TIMEZONE_SETTING, 'Europe/Berlin');
        $berlinDay = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-25');
        self::assertSame('2026-11-24 23:00:00', $berlinDay->getStartUtc()->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-25 23:00:00', $berlinDay->getEndUtcExclusive()->format('Y-m-d H:i:s'));

        Config::overrideSettingForTest(ChroniclePeriod::TIMEZONE_SETTING, 'Not/AZone');
        self::assertSame('UTC', ChroniclePeriod::getTimezone()->getName());
        $utcDay = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-25');
        self::assertSame('2026-11-25 00:00:00', $utcDay->getStartUtc()->format('Y-m-d H:i:s'));
    }

    public function testAPeriodEndingTodayIsNotOver(): void
    {
        $todayPeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, ChroniclePeriod::today());
        self::assertFalse($todayPeriod->isOver());
        self::assertTrue($todayPeriod->previous()->isOver());
    }
}
