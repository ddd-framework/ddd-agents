<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Purposes\ScheduleRunOffer;
use DDD\Domain\AI\Entities\Conversations\Purposes\ScheduleRunPurpose;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The note of the offered run purposes names each purpose's configured default rhythm and tells the model to use it
 * (leave out `cronSchedule`) instead of asking the owner for a time they did not give; the note of an edit does not,
 * because a new purpose of an existing task brings none of its defaults.
 */
class AIConversationSchedulesServiceRunPurposeDefaultRhythmTest extends UnitTestCase
{
    public function testTheNoteOfANewTaskNamesTheConfiguredDefaultRhythmAndTheRuleToUseIt(): void
    {
        $note = $this->getSchedulesService()->buildRunPurposeOfferNoteOfPurposes([
            $this->buildOfferedPurpose('Schedule.Run.StockCheck', '30 6 * * 1-5'),
        ]);

        self::assertStringContainsString(AIConversationSchedulesService::RUN_PURPOSE_OFFER_DEFAULT_RHYTHM_LEAD . ' `30 6 * * 1-5` (Monday to Friday 06:30).', $note);
        self::assertStringContainsString(AIConversationSchedulesService::RUN_PURPOSE_OFFER_DEFAULT_RHYTHM_RULE, $note);
        self::assertStringContainsString('leave out `cronSchedule`', $note);
        self::assertStringContainsString('Do not ask the owner for a time or rhythm they did not give', $note);
    }

    public function testTheNoteFollowsTheConfiguredValueAndKeepsACronWithoutWordsAsItIs(): void
    {
        $note = $this->getSchedulesService()->buildRunPurposeOfferNoteOfPurposes([
            $this->buildOfferedPurpose('Schedule.Run.Daily', '0 7 * * *'),
            $this->buildOfferedPurpose('Schedule.Run.Interval', '*/30 8-18 * * *'),
        ]);

        self::assertStringContainsString('`0 7 * * *` (every day 07:00).', $note);
        self::assertStringContainsString('`*/30 8-18 * * *`.', $note, 'a cron of another shape is shown as configured');
    }

    public function testWithoutADefaultRhythmAndInTheNoteOfAnEditTheRuleIsNotAdded(): void
    {
        $schedulesService = $this->getSchedulesService();
        $noteWithoutDefault = $schedulesService->buildRunPurposeOfferNoteOfPurposes([$this->buildOfferedPurpose('Schedule.Run.Report', null)]);
        self::assertStringNotContainsString(AIConversationSchedulesService::RUN_PURPOSE_OFFER_DEFAULT_RHYTHM_LEAD, $noteWithoutDefault);
        self::assertStringNotContainsString(AIConversationSchedulesService::RUN_PURPOSE_OFFER_DEFAULT_RHYTHM_RULE, $noteWithoutDefault);

        $noteOfUpdate = $schedulesService->buildRunPurposeOfferNoteOfPurposes([$this->buildOfferedPurpose('Schedule.Run.Daily', '0 7 * * *')], true);
        self::assertStringNotContainsString('0 7 * * *', $noteOfUpdate, 'a new purpose of an existing task brings no rhythm');
        self::assertStringEndsWith(AIConversationSchedulesService::RUN_PURPOSE_OFFER_NOTE_RULE_OF_UPDATE, $noteOfUpdate);
        self::assertSame('', $schedulesService->buildRunPurposeOfferNoteOfPurposes([]));
    }

    public function testTheDefaultRhythmInWords(): void
    {
        $expectedWordsByCron = [
            '0 7 * * *' => 'every day 07:00',
            '0 6 * * 1-5' => 'Monday to Friday 06:00',
            '30 8 * * 1' => 'every Monday 08:30',
            '0 9 * * 1,4' => 'every Monday, Thursday 09:00',
            '0 8 1 * *' => 'on day 1 of every month 08:00',
            '0 7 * 1 *' => null,
            '@daily' => null,
        ];
        foreach ($expectedWordsByCron as $cron => $expectedWords) {
            $scheduleRunOffer = new ScheduleRunOffer();
            $scheduleRunOffer->defaultCron = $cron;
            self::assertSame($expectedWords, $scheduleRunOffer->describeDefaultCron(), $cron);
        }
    }

    protected function buildOfferedPurpose(string $purposeName, ?string $defaultCron): ScheduleRunPurpose
    {
        $scheduleRunPurpose = new ScheduleRunPurpose();
        $scheduleRunPurpose->name = $purposeName;
        $scheduleRunPurpose->scheduleOffer = ScheduleRunOffer::fromFrontmatter([
            'title' => 'Title of ' . $purposeName,
            'decisionCriteria' => 'The owner wants the work of ' . $purposeName . ' done on a rhythm.',
            'defaultCron' => $defaultCron,
        ]);
        return $scheduleRunPurpose;
    }

    protected function getSchedulesService(): AIConversationSchedulesService
    {
        /** @var AIConversationSchedulesService $aIConversationSchedulesService */
        $aIConversationSchedulesService = DDDService::instance()->getService(AIConversationSchedulesService::class);
        return $aIConversationSchedulesService;
    }
}
