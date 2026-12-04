<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The previous run's outcome in the seed of the next run: without widget blocks and at most
 * {@see AIConversationSchedulesService::SEED_PREVIOUS_RUN_OUTCOME_MAX_CHARS} characters with a visible cut mark — the
 * run's whole last answer stands in when it has no summary, and it lands in the user role of the next run.
 */
class ScheduleRunSeedOutcomeTest extends UnitTestCase
{
    public function testWidgetBlocksAreLeftOut(): void
    {
        $answerText = "Drei Tickets beantwortet.\n\n```widget\n{\"type\":\"QuickReplies\",\"options\":[\"Ja\",\"Nein\"]}\n```";

        self::assertSame('Drei Tickets beantwortet.', AIConversationSchedulesService::buildPreviousRunOutcomeForSeed($answerText));
    }

    public function testALongOutcomeIsCutWithAMark(): void
    {
        $seedOutcome = AIConversationSchedulesService::buildPreviousRunOutcomeForSeed(str_repeat('Ergebnis ', 600));

        self::assertLessThanOrEqual(AIConversationSchedulesService::SEED_PREVIOUS_RUN_OUTCOME_MAX_CHARS, mb_strlen((string)$seedOutcome), 'at most the limit');
        self::assertGreaterThan(AIConversationSchedulesService::SEED_PREVIOUS_RUN_OUTCOME_MAX_CHARS - 20, mb_strlen((string)$seedOutcome), 'cut at the limit, not shorter');
        self::assertStringEndsWith(AIConversationSchedulesService::SEED_PREVIOUS_RUN_OUTCOME_CUT_MARK, (string)$seedOutcome);
    }

    public function testAShortOutcomeStaysAndAnAnswerOfWidgetsOnlyGivesNone(): void
    {
        self::assertSame('Alles erledigt.', AIConversationSchedulesService::buildPreviousRunOutcomeForSeed('  Alles erledigt. '));
        self::assertNull(AIConversationSchedulesService::buildPreviousRunOutcomeForSeed("```widget\n{\"type\":\"QuickReplies\",\"options\":[\"Ja\"]}\n```"));
        self::assertNull(AIConversationSchedulesService::buildPreviousRunOutcomeForSeed(null));
    }
}
