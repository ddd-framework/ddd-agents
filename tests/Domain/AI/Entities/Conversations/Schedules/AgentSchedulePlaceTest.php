<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\Schedules\AgentSchedulePlace;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Where a schedule lives as an admin list shows it ({@see AgentSchedulePlace}): what the package knows without the
 * application, and the list filter.
 */
class AgentSchedulePlaceTest extends IntegrationTestCase
{
    public function testAScheduleOfASpaceIsPlacedInThatSpace(): void
    {
        $schedule = AIConversationSchedule::newInstance();
        $schedule->agentSpaceId = 12;

        $place = AgentSchedulePlace::ofSchedule($schedule);

        self::assertSame([12, AgentSchedulePlace::KIND_SPACE, null, null], [$place->agentSpaceId, $place->kind, $place->recordId, $place->name]);
    }

    public function testAScheduleWithoutASpaceIsPlacedAtAccountLevel(): void
    {
        $place = AgentSchedulePlace::ofSchedule(AIConversationSchedule::newInstance());

        self::assertSame([null, AgentSchedulePlace::KIND_ACCOUNT], [$place->agentSpaceId, $place->kind]);
    }

    /** @return array<string, array{0: string|null, 1: int|null, 2: bool}> */
    public static function filters(): array
    {
        return [
            'no kind: every place' => [null, null, true],
            'an empty kind: every place' => ['', 9, true],
            'the kind of the place' => ['TEAM', null, true],
            'the kind and the record of the place' => ['TEAM', 5, true],
            'the kind and another record' => ['TEAM', 6, false],
            'another kind' => ['PROJECT', 5, false],
        ];
    }

    #[DataProvider('filters')]
    public function testAPlacePassesAFilterOfItsKindAndRecord(?string $kind, ?int $recordId, bool $expectedMatch): void
    {
        self::assertSame($expectedMatch, AgentSchedulePlace::of(12, 'TEAM', 5, 'Support team')->matchesFilter($kind, $recordId));
    }
}
