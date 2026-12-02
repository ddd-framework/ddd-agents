<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleRunSummary;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Schedules\DBAIConversationScheduleModel;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use ReflectionMethod;

/**
 * What an owner's stop of a running turn leaves for its readers, against the database on both engines: the final row
 * carries the marker of a stop, so the worker that drove the turn tells a stop from a claim another worker took (it
 * ends without a release and without an error only for the stop), a reader of a message window finds the stopped
 * turn, the text is written in the language the turn answers in, and the run of a schedule shows the stop in the run
 * history while its schedule counts neither a failure nor a success.
 */
class AIConversationStoppedTurnFactsDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 11;

    protected const int CONVERSATION_ID = 100;

    protected const string RUN_TOKEN_OF_THE_WORKER = 'token-of-a-worker';

    protected function setUp(): void
    {
        parent::setUp();
        // the callers of the stop have decided who may stop; the reads of this test are a worker's
        DDDService::instance()->deactivateEntityRightsRestrictions();
        AIConversationRunClaimsService::forgetRunTokensClaimedInThisProcess();
        $this->replaceService(AIConversationRealtimeSignalService::class, new RecordingRealtimeSignalService());
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        AIConversationRunClaimsService::forgetRunTokensClaimedInThisProcess();
        AIConversationMessagesService::forgetClaimFencedWriteStateForNewJob();
        $connection = $this->getDatabaseConnection();
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
    }

    public function testTheFinalRowOfAStopCarriesItsMarkerAndTheStoppedTurnIsFoundInItsMessageWindow(): void
    {
        $this->insertRunningConversation(self::CONVERSATION_ID);
        $this->insertTextRow(9000, self::CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertTextRow(9001, self::CONVERSATION_ID, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT);
        $this->insertTextRow(9002, self::CONVERSATION_ID, 2, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $runClaimsService = $this->getRunClaimsService();

        self::assertFalse($runClaimsService->wasTurnStoppedByOwnerBetweenMessageIndexes($this->buildConversation(self::CONVERSATION_ID), 0), 'nothing was stopped yet');
        self::assertTrue($runClaimsService->stopLiveTurn($this->buildConversation(self::CONVERSATION_ID)));

        $finalRow = $this->findStoredMessageRowsInOrder(self::CONVERSATION_ID)[3];
        self::assertSame(AIConversationMessage::MESSAGE_TEXT, $finalRow['messageType']);
        self::assertSame(AIConversationMessage::ROLE_ASSISTANT, $finalRow['role']);
        self::assertSame(AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER, $finalRow['signalSource'], 'the final row of a stop says that it is one');

        $conversation = $this->buildConversation(self::CONVERSATION_ID);
        self::assertTrue($runClaimsService->wasTurnStoppedByOwnerBetweenMessageIndexes($conversation, 2), 'the window of the stopped turn, open end');
        self::assertTrue($runClaimsService->wasTurnStoppedByOwnerBetweenMessageIndexes($conversation, 2, 4));
        self::assertFalse($runClaimsService->wasTurnStoppedByOwnerBetweenMessageIndexes($conversation, 0, 2), 'the turn before was answered');
        self::assertFalse($runClaimsService->wasTurnStoppedByOwnerBetweenMessageIndexes($conversation, 4), 'a turn after the stop is no stopped turn');

        // the worker that drove the stopped turn (rows above index 2) lost its claim to the stop: it ends quietly
        self::assertTrue($this->endsWorkerOfTurnStoppedByOwner($conversation, 2));
        // the worker of a LATER turn that loses its claim lost it to another worker: every existing path applies
        self::assertFalse($this->endsWorkerOfTurnStoppedByOwner($conversation, 3));
    }

    public function testAClaimAnotherWorkerTookIsNoStop(): void
    {
        $this->insertRunningConversation(self::CONVERSATION_ID, ['runToken' => 'token-of-the-worker-that-took-over']);
        $this->insertTextRow(9000, self::CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertTextRow(9001, self::CONVERSATION_ID, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT);

        self::assertFalse(
            $this->endsWorkerOfTurnStoppedByOwner($this->buildConversation(self::CONVERSATION_ID), 0),
            'an assistant text without the marker of a stop: the claim went to another worker'
        );
    }

    public function testTheTextOfAStopIsWrittenInTheLanguageTheTurnAnswersIn(): void
    {
        $recordingTranslationService = new RecordingOwnerFacingTextTranslationService();
        $this->replaceService(\DDD\Domain\AI\Services\Conversations\AgentOwnerFacingTextTranslationService::class, $recordingTranslationService);
        // the reply-language decision of the newest owner message (index 2) says German
        $this->insertRunningConversation(self::CONVERSATION_ID, [
            'agentWorkingState' => json_encode([
                'environment' => AIConversationsService::currentEnvironment(),
                'replyLanguageDecision' => ['languageCode' => 'de', 'source' => 'WRITTEN', 'decidedBy' => 'jev', 'ownerMessageIndex' => 2],
            ]),
        ]);
        $this->insertTextRow(9000, self::CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertTextRow(9001, self::CONVERSATION_ID, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT);
        $this->insertTextRow(9002, self::CONVERSATION_ID, 2, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);

        self::assertTrue($this->getRunClaimsService()->stopLiveTurn($this->findConversation(self::CONVERSATION_ID)));

        // no step of the turn yet: both stop texts are ready in German, the neutral one is written
        self::assertSame(
            [[AIConversationRunClaimsService::STOPPED_BY_OWNER_REPLY, 'de'], [AIConversationRunClaimsService::STOPPED_BEFORE_ANY_STEP_REPLY, 'de']],
            $recordingTranslationService->translatedTexts
        );
        self::assertSame('[de] ' . AIConversationRunClaimsService::STOPPED_BEFORE_ANY_STEP_REPLY, $this->findStoredMessageRowsInOrder(self::CONVERSATION_ID)[3]['message']);
    }

    public function testADecisionOfAnEarlierTurnDoesNotNameTheLanguageOfTheStoppedTurn(): void
    {
        $recordingTranslationService = new RecordingOwnerFacingTextTranslationService();
        $this->replaceService(\DDD\Domain\AI\Services\Conversations\AgentOwnerFacingTextTranslationService::class, $recordingTranslationService);
        // the stamp belongs to the owner message at index 0; the turn that is stopped started at index 2
        $this->insertRunningConversation(self::CONVERSATION_ID, [
            'agentWorkingState' => json_encode([
                'environment' => AIConversationsService::currentEnvironment(),
                'replyLanguageDecision' => ['languageCode' => 'de', 'source' => 'WRITTEN', 'decidedBy' => 'jev', 'ownerMessageIndex' => 0],
            ]),
        ]);
        $this->insertTextRow(9000, self::CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertTextRow(9001, self::CONVERSATION_ID, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT);
        $this->insertTextRow(9002, self::CONVERSATION_ID, 2, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $conversation = $this->findConversation(self::CONVERSATION_ID);
        $configuredLanguageCode = $conversation->resolveUserLanguageCode();

        self::assertTrue($this->getRunClaimsService()->stopLiveTurn($conversation));

        self::assertSame(
            [[AIConversationRunClaimsService::STOPPED_BY_OWNER_REPLY, $configuredLanguageCode], [AIConversationRunClaimsService::STOPPED_BEFORE_ANY_STEP_REPLY, $configuredLanguageCode]],
            $recordingTranslationService->translatedTexts,
            'the configured language of the conversation'
        );
    }

    public function testAStoppedRunOfAScheduleShowsTheStopInTheRunHistoryAndCountsAsNeitherFailureNorSuccess(): void
    {
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'owner@example.test']);
        $this->insertSchedule(31, ['schedule' => '0 7 * * 1', 'failureStreak' => 1]);
        $this->insertSchedule(32, ['oneTimeAt' => $this->formatMomentSecondsAgo(120)]);
        $this->insertRunningConversation(self::CONVERSATION_ID, ['scheduleId' => 31, 'accountId' => self::ACCOUNT_ID]);
        $this->insertTextRow(9000, self::CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertRunningConversation(101, ['scheduleId' => 32, 'accountId' => self::ACCOUNT_ID]);
        $this->insertTextRow(9100, 101, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        // an answered run of the recurring schedule, and one that went on after a stop
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 99, 'scheduleId' => 31, 'accountId' => self::ACCOUNT_ID, 'runState' => AIConversationRunState::IDLE, 'summary' => json_encode(['title' => 'Report', 'text' => 'Done', 'outcome' => 'The report was sent.'])]);
        $this->insertTextRow(8900, 99, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertTextRow(8901, 99, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER);
        $this->insertTextRow(8902, 99, 2, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertTextRow(8903, 99, 3, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT);

        self::assertTrue($this->getRunClaimsService()->stopLiveTurn($this->findConversation(self::CONVERSATION_ID)));
        self::assertTrue($this->getRunClaimsService()->stopLiveTurn($this->findConversation(101)));

        $recurringSchedule = $this->findStoredRow(DBAIConversationScheduleModel::getTableName(), 31);
        self::assertSame(1, (int)$recurringSchedule['failureStreak'], 'a stop is no failure and clears none');
        self::assertNull($recurringSchedule['lastFailedAt']);
        self::assertSame(AIConversationScheduleStatus::ACTIVE, $recurringSchedule['status'], 'a recurring schedule goes on');
        self::assertSame(AIConversationScheduleStatus::DONE, $this->findStoredRow(DBAIConversationScheduleModel::getTableName(), 32)['status'], 'the single execution of a one-time schedule has ended');

        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        $runsOfTheRecurringSchedule = $aIConversationsService->findScheduleRunSummaries(31);
        self::assertSame([self::CONVERSATION_ID, 99], array_map(static fn (AIConversationScheduleRunSummary $run): int => $run->conversationId, $runsOfTheRecurringSchedule));
        [$stoppedRun, $runThatWentOn] = $runsOfTheRecurringSchedule;
        self::assertSame(AIConversationRunState::IDLE, $stoppedRun->runState);
        self::assertNotNull($stoppedRun->stoppedByOwnerAt);
        self::assertSame(AIConversationScheduleRunSummary::STOPPED_RUN_OUTCOME, $stoppedRun->outcome, 'the run history names the stop as the outcome of the run');
        self::assertNull($runThatWentOn->stoppedByOwnerAt, 'a text was written after the stop: the run went on');
        self::assertSame('The report was sent.', $runThatWentOn->outcome);

        $newestRunByScheduleId = $aIConversationsService->findNewestScheduleRunSummaryPerSchedule([31, 32]);
        self::assertSame(self::CONVERSATION_ID, $newestRunByScheduleId[31]->conversationId);
        self::assertNotNull($newestRunByScheduleId[31]->stoppedByOwnerAt);
        self::assertSame(AIConversationScheduleRunSummary::STOPPED_RUN_OUTCOME, $newestRunByScheduleId[31]->outcomeExcerpt);
        self::assertNotNull($newestRunByScheduleId[32]->stoppedByOwnerAt);
    }

    /** Asks the agent service whether the worker of the turn above `$highestIndexBeforeTurn` lost its claim to a stop. */
    protected function endsWorkerOfTurnStoppedByOwner(AIConversation $conversation, int $highestIndexBeforeTurn): bool
    {
        /** @var AIConversationAgentService $aIConversationAgentService */
        $aIConversationAgentService = DDDService::instance()->getService(AIConversationAgentService::class);
        return (bool)(new ReflectionMethod($aIConversationAgentService, 'endsWorkerOfTurnStoppedByOwner'))->invoke($aIConversationAgentService, $conversation, $highestIndexBeforeTurn);
    }

    protected function getRunClaimsService(): AIConversationRunClaimsService
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        return $aIConversationRunClaimsService;
    }

    /** A conversation object that names the stored row `$conversationId` and nothing else. */
    protected function buildConversation(int $conversationId): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = $conversationId;
        return $conversation;
    }

    /** The stored conversation as a request loads it (its working state and its schedule id are read). */
    protected function findConversation(int $conversationId): AIConversation
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        $conversation = $aIConversationsService->find($conversationId, false);
        self::assertInstanceOf(AIConversation::class, $conversation);
        return $conversation;
    }

    /** The moment `$seconds` before now as the database stores it. */
    protected function formatMomentSecondsAgo(int $seconds): string
    {
        return (new DateTime())->modify('-' . $seconds . ' seconds')->format('Y-m-d H:i:s');
    }

    /**
     * A conversation a worker drives, stamped with the environment this process runs in.
     *
     * @param array<string, mixed> $columnValues Columns that differ from a plain running row
     */
    protected function insertRunningConversation(int $conversationId, array $columnValues = []): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), $columnValues + [
            'id' => $conversationId,
            'runState' => AIConversationRunState::RUNNING,
            'runToken' => self::RUN_TOKEN_OF_THE_WORKER,
            'runHeartbeatAt' => $this->formatMomentSecondsAgo(20),
            'lastInboundMessageAt' => $this->formatMomentSecondsAgo(200),
            'agentWorkingState' => json_encode(['environment' => AIConversationsService::currentEnvironment()]),
        ]);
    }

    protected function insertTextRow(int $messageId, int $conversationId, int $indexInConversation, string $role, string $authorType, ?string $signalSource = null): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => $role,
            'authorType' => $authorType,
            'signalSource' => $signalSource,
            'message' => 'text of row ' . $messageId,
        ]);
    }

    /** @param array<string, mixed> $columnValues */
    protected function insertSchedule(int $scheduleId, array $columnValues): void
    {
        $this->insertRow(DBAIConversationScheduleModel::getTableName(), $columnValues + [
            'id' => $scheduleId,
            'accountId' => self::ACCOUNT_ID,
            'task' => 'a task of schedule ' . $scheduleId,
            'status' => AIConversationScheduleStatus::ACTIVE,
            'iterationsUsed' => 0,
            'failureStreak' => 0,
            'created' => $this->formatMomentSecondsAgo(86400),
        ]);
    }

    /** @return array<int, array<string, mixed>> The stored message rows of the conversation, by `indexInConversation` */
    protected function findStoredMessageRowsInOrder(int $conversationId): array
    {
        $sqlDialect = $this->getSqlDialect();
        return $this->getDatabaseConnection()->fetchAllAssociative(
            'SELECT * FROM ' . $sqlDialect->quote(DBAIConversationMessageModel::getTableName())
            . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ? ORDER BY ' . $sqlDialect->quote('indexInConversation') . ' ASC',
            [$conversationId]
        );
    }
}
