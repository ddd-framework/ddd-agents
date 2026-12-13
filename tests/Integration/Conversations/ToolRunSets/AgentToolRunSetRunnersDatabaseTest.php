<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolRunSetsService;

/**
 * The runners of a set ({@see AgentToolRunSetsService::startHelperRunnersOfSet()}), on both engines: the set run starts
 * helper processes that claim items of the same set, start their calls and drive their turns beside it, so the item
 * turns (whose file store takes the time) run at once instead of one after the other. Every item is driven exactly
 * once and booked exactly once, in the process that drives it; the set run waits for its helpers, shows ONE contact
 * sheet with every picture in the set's order and resumes the parent once. The provider is a fake whose calls take
 * 0.3 s; the sink's store takes 0.5 s (the drive's upload and scan wait); every runner writes its turns into one log.
 */
class AgentToolRunSetRunnersDatabaseTest extends PictureSetDatabaseTestCase
{
    protected const float SINK_WRITE_SECONDS = 0.5;

    /** @var string|null The turn log of this test; null while setUp did not get to the service (a skipped test) */
    protected ?string $turnLogFilePath = null;

    protected function createToolRunSetsService(): ToolRunSetsServiceWithDoubles
    {
        $this->turnLogFilePath = (string)tempnam(sys_get_temp_dir(), 'ddd-agents-set-turns-');
        $toolRunSetsServiceWithHelperRunners = new ToolRunSetsServiceWithHelperRunners();
        $toolRunSetsServiceWithHelperRunners->turnLogFilePath = $this->turnLogFilePath;
        $toolRunSetsServiceWithHelperRunners->recordingSetRunAgentService->turnLogFilePath = $this->turnLogFilePath;
        $toolRunSetsServiceWithHelperRunners->setRunAgentImageGenerationService->countingAgentFileSinksService->writeSeconds = static::SINK_WRITE_SECONDS;
        return $toolRunSetsServiceWithHelperRunners;
    }

    protected function onTearDown(): void
    {
        if ($this->turnLogFilePath !== null) {
            @unlink($this->turnLogFilePath);
            $this->turnLogFilePath = null;
        }
        parent::onTearDown();
    }

    /**
     * The turns every runner logged
     *
     * @return array<int, array{conversationId: int, pid: int, startedAt: float, endedAt: float, bookings: int, failed: bool}>
     */
    protected function readTurnLog(): array
    {
        $turnLogLines = array_filter(explode("\n", (string)file_get_contents((string)$this->turnLogFilePath)));
        return array_values(array_map(static fn(string $turnLogLine): array => json_decode($turnLogLine, true), $turnLogLines));
    }

    /**
     * The most turns that ran at the same moment
     *
     * @param array<int, array{startedAt: float, endedAt: float}> $loggedTurns
     */
    protected function findMostTurnsAtOnce(array $loggedTurns): int
    {
        $turnEvents = [];
        foreach ($loggedTurns as $loggedTurn) {
            $turnEvents[] = [$loggedTurn['startedAt'], 1];
            $turnEvents[] = [$loggedTurn['endedAt'], -1];
        }
        usort($turnEvents, static fn(array $first, array $second): int => $first[0] <=> $second[0] ?: $first[1] <=> $second[1]);
        $turnsAtOnce = 0;
        $mostTurnsAtOnce = 0;
        foreach ($turnEvents as $turnEvent) {
            $turnsAtOnce += $turnEvent[1];
            $mostTurnsAtOnce = max($mostTurnsAtOnce, $turnsAtOnce);
        }
        return $mostTurnsAtOnce;
    }

    protected function getToolRunSetsServiceWithHelperRunners(): ToolRunSetsServiceWithHelperRunners
    {
        /** @var ToolRunSetsServiceWithHelperRunners $toolRunSetsServiceWithHelperRunners */
        $toolRunSetsServiceWithHelperRunners = $this->toolRunSetsService;
        return $toolRunSetsServiceWithHelperRunners;
    }

    public function testFourRunnersDriveTheItemTurnsAtOnceAndBookEveryPictureOnce(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(12);
        $this->toolRunSetsService->recordingSetRunAgentService->toolRunSetsServiceOfTheOpenedTurn = $this->toolRunSetsService;

        $startedAt = microtime(true);
        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));
        $wallSeconds = microtime(true) - $startedAt;

        $loggedTurns = $this->readTurnLog();
        $runnerProcessIds = array_unique(array_column($loggedTurns, 'pid'));
        $mostTurnsAtOnce = $this->findMostTurnsAtOnce($loggedTurns);
        fwrite(STDERR, sprintf(
            "\n[set runners] 12 pictures, store %.1f s each: wall %.2f s with %d runners, at most %d turns at once (one runner: at least %.1f s)\n",
            static::SINK_WRITE_SECONDS,
            $wallSeconds,
            count($runnerProcessIds),
            $mostTurnsAtOnce,
            12 * static::SINK_WRITE_SECONDS
        ));
        $drivenConversationIds = array_column($loggedTurns, 'conversationId');
        sort($drivenConversationIds);
        self::assertSame(range(801, 812), $drivenConversationIds, 'every item\'s turn exactly once, across the runners');
        self::assertSame(array_fill(0, 12, 1), array_column($loggedTurns, 'bookings'), 'one booking per picture, in the process that drove its turn');
        self::assertSame(array_fill(0, 12, false), array_column($loggedTurns, 'failed'));
        self::assertSame(3, $this->getToolRunSetsServiceWithHelperRunners()->startedHelperRunnerCount);
        self::assertGreaterThanOrEqual(2, count($runnerProcessIds), 'the turns ran in several processes');
        self::assertGreaterThanOrEqual(2, $mostTurnsAtOnce, 'item turns ran at the same time');
        self::assertLessThan(12 * static::SINK_WRITE_SECONDS * 0.75, $wallSeconds, 'the stores did not run one after the other');
        for ($number = 1; $number <= 12; $number++) {
            self::assertSame(AIConversationRunState::COMPLETED, $this->findStoredConversation(800 + $number)['runState']);
        }
        self::assertSame([self::PARENT_CONVERSATION_ID], $this->toolRunSetsService->recordingSetRunAgentService->resumedConversationIds, 'the parent is resumed once, by the set run, after its helpers ended');
        self::assertSame([1], $this->toolRunSetsService->recordingSetRunAgentService->contactSheetsWrittenByOpenedTurns, 'one contact sheet');
        $sheetRows = $this->getDatabaseConnection()->fetchAllAssociative(
            'SELECT * FROM `' . DBAIConversationMessageModel::getTableName() . '` WHERE `aiConversationId` = ? AND `messageType` = ?',
            [self::PARENT_CONVERSATION_ID, AIConversationMessage::MESSAGE_TOOL_CALL]
        );
        $sheetToolCalls = array_values(array_filter(array_map(static fn(array $row): array => json_decode((string)$row['toolCall'], true), $sheetRows), static fn(array $toolCall): bool => ($toolCall['name'] ?? '') === AgentToolRunSetsService::CONTACT_SHEET_TOOL_NAME));
        self::assertCount(1, $sheetToolCalls);
        $sheetToolCall = $sheetToolCalls[0];
        $expectedLabels = implode(' · ', array_map(static fn(int $number): string => $number . ' picture ' . $number, range(1, 12)));
        self::assertStringContainsString('Contact sheet of the set (12 pictures, tile k = picture k: ' . $expectedLabels . ')', (string)$sheetToolCall['result'], 'the helpers\' tiles joined the sheet, in the set\'s order');
        self::assertFalse($this->toolRunSetsService->isToolRunSetRunInThisProcess($this->findSetOfItem(1)));
        self::assertSame([], glob(sys_get_temp_dir() . '/' . AgentToolRunSetsService::HELPER_RUNNER_RESULT_FILE_PREFIX . '*') ?: [], 'no result file is left behind');
    }

    public function testOneRunnerDrivesEveryTurnInTheSetRunsProcessOneAfterTheOther(): void
    {
        $this->getToolRunSetsServiceWithHelperRunners()->maxRunnersOfSet = 1;
        $this->insertParentConversation();
        $this->insertPictureSet(6);

        $startedAt = microtime(true);
        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));
        $wallSeconds = microtime(true) - $startedAt;

        $loggedTurns = $this->readTurnLog();
        fwrite(STDERR, sprintf("\n[set runners] 6 pictures, store %.1f s each, one runner: wall %.2f s\n", static::SINK_WRITE_SECONDS, $wallSeconds));
        self::assertSame([getmypid()], array_values(array_unique(array_column($loggedTurns, 'pid'))), 'no helper process');
        self::assertSame(1, $this->findMostTurnsAtOnce($loggedTurns));
        self::assertGreaterThanOrEqual(6 * static::SINK_WRITE_SECONDS, $wallSeconds);
        self::assertSame(array_fill(0, 6, 1), array_column($loggedTurns, 'bookings'));
    }

    public function testASetOfTwoStartsOneHelperOnly(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(2);

        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));

        $loggedTurns = $this->readTurnLog();
        self::assertSame(1, $this->getToolRunSetsServiceWithHelperRunners()->startedHelperRunnerCount, 'one helper beside the set run: never more runners than items');
        $drivenConversationIds = array_column($loggedTurns, 'conversationId');
        sort($drivenConversationIds);
        self::assertSame([801, 802], $drivenConversationIds, 'each item once, whichever runner took it');
        self::assertSame([self::PARENT_CONVERSATION_ID], $this->toolRunSetsService->recordingSetRunAgentService->resumedConversationIds);
    }

    public function testTheShareOfOneRunnerIsThePoolOrTheSetSplitEvenly(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(4);
        $agentToolRunSet = $this->findSetOfItem(1);

        self::assertSame(3, $this->toolRunSetsService->findMaxHeldItemsOfRunner($agentToolRunSet, 4), 'the pool of 12 tool runs over 4 runners');
        self::assertSame(12, $this->toolRunSetsService->findMaxHeldItemsOfRunner($agentToolRunSet, 1));
        self::assertSame(4, $this->toolRunSetsService->countUnfinishedItemsOfSet($agentToolRunSet));
    }
}
