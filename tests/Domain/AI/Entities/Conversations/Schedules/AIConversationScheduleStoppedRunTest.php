<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentLoopStopReason;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleNewestRun;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleRunSummary;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A run of a schedule the owner stopped, as the run history reads it (no database): the row of the read says when the
 * run was stopped, the statement finds the final row of a stop only while no text follows it, and the loop's stop
 * reason says whether a worker lost its claim.
 */
class AIConversationScheduleStoppedRunTest extends UnitTestCase
{
    public function testARunRowSaysWhenTheRunWasStoppedAndARowWithoutTheColumnIsNoStoppedRun(): void
    {
        $stoppedRun = AIConversationScheduleRunSummary::fromRunSummaryRow([
            'conversationId' => 100, 'created' => '2030-01-01 07:00:00', 'runState' => 'IDLE', 'title' => null, 'outcome' => null,
            'costInUSD' => '0.01234', 'stoppedByOwnerAt' => '2030-01-01 07:00:40',
        ]);
        self::assertSame('2030-01-01 07:00:40', $stoppedRun->stoppedByOwnerAt);
        self::assertNull($stoppedRun->outcome, 'the read names the stop as the outcome; the row itself has none');

        $answeredRun = AIConversationScheduleRunSummary::fromRunSummaryRow([
            'conversationId' => 99, 'created' => '2030-01-01 07:00:00', 'runState' => 'IDLE', 'title' => 'Report', 'outcome' => 'Sent.',
            'costInUSD' => '0.5', 'stoppedByOwnerAt' => null,
        ]);
        self::assertNull($answeredRun->stoppedByOwnerAt);
        self::assertSame('Sent.', $answeredRun->outcome);

        $rowOfAnOlderRead = ['conversationId' => 98, 'created' => '2030-01-01 07:00:00', 'runState' => 'IDLE', 'title' => null, 'outcome' => null, 'costInUSD' => 0];
        self::assertNull(AIConversationScheduleRunSummary::fromRunSummaryRow($rowOfAnOlderRead)->stoppedByOwnerAt);

        $newestRun = AIConversationScheduleNewestRun::fromNewestRunRow(['scheduleId' => 31, 'conversationId' => 100, 'runState' => 'IDLE', 'outcome' => null, 'stoppedByOwnerAt' => '2030-01-01 07:00:40']);
        self::assertSame('2030-01-01 07:00:40', $newestRun->stoppedByOwnerAt);
        self::assertNull(AIConversationScheduleNewestRun::fromNewestRunRow(['scheduleId' => 31, 'conversationId' => 100, 'runState' => 'IDLE', 'outcome' => 'Sent.'])->stoppedByOwnerAt);
    }

    public function testTheStatementFindsTheFinalRowOfAStopOnlyWhileNoTextFollowsIt(): void
    {
        $conversationsService = (new ReflectionClass(AIConversationsService::class))->newInstanceWithoutConstructor();
        $messagesTable = DBAIConversationMessageModel::getTableName();

        $sql = (string)(new ReflectionMethod($conversationsService, 'buildStoppedByOwnerAtOfRunSql'))->invoke($conversationsService, '`run`.`id`');
        $parameters = (new ReflectionMethod($conversationsService, 'buildStoppedByOwnerAtOfRunParameters'))->invoke($conversationsService);

        self::assertStringStartsWith("SELECT `stoppedText`.`created` FROM `{$messagesTable}` `stoppedText` WHERE `stoppedText`.`aiConversationId` = `run`.`id`", $sql);
        self::assertStringContainsString('`stoppedText`.`signalSource` = :stoppedRunMarker', $sql);
        self::assertStringContainsString('`stoppedText`.`truncatedAt` IS NULL', $sql);
        self::assertStringContainsString('NOT EXISTS (SELECT 1 FROM `' . $messagesTable . '` `laterText`', $sql, 'a run that went on after a stop is no stopped run');
        self::assertStringContainsString('`laterText`.`indexInConversation` > `stoppedText`.`indexInConversation`', $sql);
        self::assertStringEndsWith('ORDER BY `stoppedText`.`indexInConversation` DESC LIMIT 1', $sql);
        self::assertSame(
            ['stoppedRunTextType' => AIConversationMessage::MESSAGE_TEXT, 'stoppedRunMarker' => AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER],
            $parameters,
            'every value is bound'
        );
    }

    public function testTheStopReasonOfALoopSaysWhetherTheWorkerLostItsClaim(): void
    {
        self::assertTrue(AgentLoopStopReason::claimLost()->isClaimLost());
        self::assertTrue(AgentLoopStopReason::claimLostAfter(null)->isClaimLost());
        self::assertFalse(AgentLoopStopReason::answered()->isClaimLost());
        self::assertFalse(AgentLoopStopReason::stepBudgetReached()->isClaimLost());
    }
}
