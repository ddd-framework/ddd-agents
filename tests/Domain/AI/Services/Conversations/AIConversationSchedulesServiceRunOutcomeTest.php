<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationSummary;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Base\Entities\StaticRegistry;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The outcome a finished run's owner notice ("✅ Your task … has run. Result: …") and the seed of the next run carry
 * ({@see AIConversationSchedulesService::findOutcomeTextOfRunConversation()}): the run's stored summary only while it
 * covers the run's newest answer. A run whose first turn started a background job and rested, and whose second turn
 * answered after the job ended, still holds the summary of the first turn right after the second one (the refresh runs
 * asynchronously): the notice then carries the final answer, not the interim state.
 */
class AIConversationSchedulesServiceRunOutcomeTest extends IntegrationTestCase
{
    protected const int SCHEDULE_ID = 4432;

    protected const string INTERIM_ANSWER = 'The export runs in the background; the result was not there yet.';

    protected const string INTERIM_SUMMARY_OUTCOME = 'Export started in the background, no result yet.';

    protected const string FINAL_ANSWER = 'The export is done: 312 rows, three of them without an email address.';

    protected const string CURRENT_SUMMARY_OUTCOME = 'Export finished: 312 rows, three without an email address.';

    protected function onTearDown(): void
    {
        StaticRegistry::$entityServices = [];
    }

    public function testARunWithTwoTurnsAndAnOutdatedSummaryReportsTheFinalAnswer(): void
    {
        // the summary was written after the first turn: it covers up to the interim answer at index 2
        $messagesService = $this->installRun(static::buildSummary(static::INTERIM_SUMMARY_OUTCOME, 2));

        $runOutcome = (new SchedulesServiceExposingRunOutcomeDouble())->readNewestRunOutcomeText(static::buildSchedule());

        self::assertSame(static::FINAL_ANSWER, $runOutcome);
        self::assertSame([AIConversationSchedulesService::RUN_OUTCOME_NEWEST_MESSAGES_LIMIT], $messagesService->recordedLimits);
    }

    public function testARunWhoseSummaryCoversTheFinalAnswerReportsTheSummary(): void
    {
        $this->installRun(static::buildSummary(static::CURRENT_SUMMARY_OUTCOME, 4));

        $runOutcome = (new SchedulesServiceExposingRunOutcomeDouble())->readNewestRunOutcomeText(static::buildSchedule());

        self::assertSame(static::CURRENT_SUMMARY_OUTCOME, $runOutcome);
    }

    public function testASummaryWithoutACoverageMarkerCountsAsOutdated(): void
    {
        $this->installRun(static::buildSummary(static::CURRENT_SUMMARY_OUTCOME, null));

        self::assertSame(static::FINAL_ANSWER, (new SchedulesServiceExposingRunOutcomeDouble())->readNewestRunOutcomeText(static::buildSchedule()));
    }

    public function testARunWithoutASummaryReportsItsFinalAnswer(): void
    {
        $this->installRun(null);

        self::assertSame(static::FINAL_ANSWER, (new SchedulesServiceExposingRunOutcomeDouble())->readNewestRunOutcomeText(static::buildSchedule()));
    }

    public function testARunWithoutAnAnswerAmongItsNewestMessagesReportsTheSummary(): void
    {
        $this->installRun(static::buildSummary(static::INTERIM_SUMMARY_OUTCOME, 2), withAnswers: false);

        self::assertSame(static::INTERIM_SUMMARY_OUTCOME, (new SchedulesServiceExposingRunOutcomeDouble())->readNewestRunOutcomeText(static::buildSchedule()));
    }

    /**
     * The newest run of the schedule: the seed (0), the interim answer of the first turn (2), the end of the background
     * job (3) and the final answer of the second turn (4) — without the answers only the seed and the job's end.
     */
    protected function installRun(?AIConversationSummary $summary, bool $withAnswers = true): MessagesServiceWithScriptedNewestMessagesDouble
    {
        $runConversation = new AIConversation();
        $runConversation->id = 991234;
        $runConversation->scheduleId = static::SCHEDULE_ID;
        if ($summary !== null) {
            $runConversation->summary = $summary;
        }
        $rows = [static::buildRow(0, AIConversationMessage::MESSAGE_TEXT, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'Export the open requests.')];
        if ($withAnswers) {
            $rows[] = static::buildRow(2, AIConversationMessage::MESSAGE_TEXT, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, static::INTERIM_ANSWER);
        }
        $rows[] = static::buildRow(3, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::ROLE_SYSTEM, AIConversationMessage::AUTHOR_AGENT, 'Background job #17 ended.');
        if ($withAnswers) {
            $rows[] = static::buildRow(4, AIConversationMessage::MESSAGE_TEXT, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, static::FINAL_ANSWER);
        }
        $messages = new AIConversationMessages();
        foreach ($rows as $row) {
            $messages->add($row);
        }
        $messagesService = new MessagesServiceWithScriptedNewestMessagesDouble($messages);
        $this->replaceService(AIConversationsService::class, new ConversationsServiceWithScheduleRunDouble($runConversation));
        $this->replaceService(AIConversationMessagesService::class, $messagesService);
        StaticRegistry::$entityServices = [];
        return $messagesService;
    }

    protected static function buildSummary(string $outcome, ?int $coveredUpToMessageIndex): AIConversationSummary
    {
        $summary = new AIConversationSummary();
        $summary->title = 'Export of the open requests';
        $summary->outcome = $outcome;
        $summary->coveredUpToMessageIndex = $coveredUpToMessageIndex;
        return $summary;
    }

    protected static function buildRow(int $messageIndex, string $messageType, string $role, string $authorType, string $text): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->indexInConversation = $messageIndex;
        $message->messageType = $messageType;
        $message->role = $role;
        $message->authorType = $authorType;
        $message->message = $text;
        return $message;
    }

    protected static function buildSchedule(): AIConversationSchedule
    {
        $schedule = new AIConversationSchedule();
        $schedule->id = static::SCHEDULE_ID;
        return $schedule;
    }
}
