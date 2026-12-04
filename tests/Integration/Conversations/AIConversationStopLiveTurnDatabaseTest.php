<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationResumeCondition;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\Diagnostics\AIConversationResumeDiagnosis;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\SignalSources\PhoneConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Repo\DB\Conversations\Agent\DBAIConversationDelegationBatchModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Services\Conversations\AIConversationDelegationBatchesService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProvidersService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\RecordingBackgroundJobProvider;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The owner's stop of a running turn ({@see AIConversationRunClaimsService::stopLiveTurn()}) against the database, on
 * both engines: the turn ends and the conversation stays open and at rest, the worker that drove the turn has lost its
 * claim, the transcript ends on a row that says the turn was stopped and holds no tool call without an outcome, no
 * recovery pass selects the stopped conversation, the unfinished sub-agents are cancelled, the unreported background jobs
 * are stamped in the same transaction and their running work is cancelled after the commit, and the owner's next message
 * starts a turn like any other. A conversation at rest is left as it is, unless a background job still wakes it. The
 * cancel and the owner's delete end the jobs the same way; the idle finalize waits for them.
 */
class AIConversationStopLiveTurnDatabaseTest extends DatabaseTestCase
{
    protected const int ROOT_CONVERSATION_ID = 100;

    protected const string RUN_TOKEN_OF_THE_WORKER = 'token-of-a-worker';

    protected RecordingRealtimeSignalService $recordingRealtimeSignalService;

    protected RecordingBackgroundJobProvider $recordingBackgroundJobProvider;

    protected function setUp(): void
    {
        parent::setUp();
        // the callers of the stop have decided who may stop; the reads of this test are a worker's
        DDDService::instance()->deactivateEntityRightsRestrictions();
        AIConversationRunClaimsService::forgetRunTokensClaimedInThisProcess();
        $this->recordingRealtimeSignalService = new RecordingRealtimeSignalService();
        $this->replaceService(AIConversationRealtimeSignalService::class, $this->recordingRealtimeSignalService);
        $this->recordingBackgroundJobProvider = new RecordingBackgroundJobProvider();
        $agentBackgroundJobProvidersService = new AgentBackgroundJobProvidersService();
        $agentBackgroundJobProvidersService->setAgentBackgroundJobProviders([$this->recordingBackgroundJobProvider]);
        $this->replaceService(AgentBackgroundJobProvidersService::class, $agentBackgroundJobProvidersService);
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

    public function testAStopEndsARunningTurnAndLeavesTheConversationOpenAndAtRest(): void
    {
        $this->insertConversationOfThisEnvironment([
            'id' => self::ROOT_CONVERSATION_ID,
            'runState' => AIConversationRunState::RUNNING,
            'runToken' => self::RUN_TOKEN_OF_THE_WORKER,
            'runHeartbeatAt' => $this->formatMomentSecondsAgo(20),
            'lastInboundMessageAt' => $this->formatMomentSecondsAgo(200),
            'resumeAttempts' => 2,
            'reportOwedAt' => $this->formatMomentSecondsAgo(200),
        ]);
        $this->insertTextRow(9000, self::ROOT_CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertToolCallRow(9001, 1, ['toolCallId' => 'call_a', 'name' => 'read_something', 'status' => AIConversationMessage::STATUS_COMPLETED, 'result' => 'read']);
        $this->insertToolCallRow(9002, 2, ['toolCallId' => 'call_b', 'name' => 'send_something', 'status' => AIConversationMessage::STATUS_RUNNING, 'executionLease' => 'lease-of-the-call']);
        $this->insertToolCallRow(9003, 3, ['toolCallId' => 'call_c', 'name' => 'delegate', 'status' => AIConversationMessage::STATUS_PENDING]);
        $this->insertSignalRow(9004, 4, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED, AIConversationMessage::STATUS_PENDING);
        $this->insertSignalRow(9005, 5, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, AIConversationMessage::STATUS_PENDING);
        $this->insertSignalRow(9006, 6, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME, AIConversationMessage::STATUS_PENDING);
        $runClaimsService = $this->getRunClaimsService();
        $conversation = $this->buildConversation(self::ROOT_CONVERSATION_ID);

        self::assertTrue($runClaimsService->stopLiveTurn($conversation));

        $storedConversation = $this->findStoredConversation(self::ROOT_CONVERSATION_ID);
        self::assertSame(AIConversationRunState::IDLE, $storedConversation['runState'], 'at rest and open, not closed');
        self::assertNull($storedConversation['runToken']);
        self::assertNull($storedConversation['agentTurnOwedAt']);
        self::assertSame(0, (int)$storedConversation['resumeAttempts']);
        self::assertGreaterThanOrEqual((string)$storedConversation['lastInboundMessageAt'], (string)$storedConversation['runHeartbeatAt']);
        self::assertNotNull($storedConversation['reportDeliveredAt'], 'no late report for a turn nobody finished');
        self::assertSame(AIConversationRunState::IDLE, $conversation->runState);
        self::assertNull($conversation->runToken);
        self::assertFalse($this->getDatabaseConnection()->isTransactionActive());

        $storedRows = $this->findStoredMessageRowsInOrder(self::ROOT_CONVERSATION_ID);
        self::assertCount(8, $storedRows, 'one row was written: the final row');
        $finalRow = $storedRows[7];
        self::assertSame(7, (int)$finalRow['indexInConversation']);
        self::assertSame(AIConversationMessage::MESSAGE_TEXT, $finalRow['messageType']);
        self::assertSame(AIConversationMessage::ROLE_ASSISTANT, $finalRow['role']);
        self::assertSame(AIConversationMessage::AUTHOR_ASSISTANT, $finalRow['authorType']);
        self::assertSame(AIConversationRunClaimsService::STOPPED_BY_OWNER_REPLY, $finalRow['message']);

        self::assertSame(['toolCallId' => 'call_a', 'name' => 'read_something', 'status' => AIConversationMessage::STATUS_COMPLETED, 'result' => 'read'], $this->decodeToolCall($storedRows[1]));
        $stoppedCall = $this->decodeToolCall($storedRows[2]);
        self::assertSame(AIConversationMessage::STATUS_CANCELLED, $stoppedCall['status']);
        self::assertSame(AIConversationRunClaimsService::STOPPED_TOOL_CALL_RESULT, $stoppedCall['result']);
        self::assertSame('lease-of-the-call', $stoppedCall['executionLease'], 'nothing else of the call document changes');
        $stoppedDelegateCall = $this->decodeToolCall($storedRows[3]);
        self::assertSame(AIConversationMessage::STATUS_CANCELLED, $stoppedDelegateCall['status']);
        self::assertArrayNotHasKey('result', $stoppedDelegateCall, 'the answer of a delegate call is its sub-agent record');
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $storedRows[4]['status'], 'a waiting run-end notification is read where it stands');
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $storedRows[5]['status'], 'a click the turn never read is not handed to a later turn as new input');
        self::assertSame(AIConversationMessage::STATUS_PENDING, $storedRows[6]['status'], 'a run end written for the next turn of the owner keeps waiting');
        self::assertFalse($this->getMessagesService()->hasSignalWaitingThatResumesTheConversation($this->buildConversation(self::ROOT_CONVERSATION_ID)));

        $turnEndEvents = $this->findStoredTurnEndEvents(self::ROOT_CONVERSATION_ID);
        self::assertCount(1, $turnEndEvents);
        self::assertSame(0, (int)$turnEndEvents[0]['initiatorMessageIndex']);
        self::assertSame(AIConversationTurnEvent::OUTCOME_STOPPED_BY_OWNER, json_decode((string)$turnEndEvents[0]['payload'], true)['outcome']);
        self::assertSame([AIConversationRealtimeSignalService::STATUS_IDLE], $this->recordingRealtimeSignalService->publishedRunStatuses);

        // the worker that drove the turn has lost its claim: nothing of it reaches the conversation any more
        self::assertFalse($runClaimsService->heartbeat($this->buildConversation(self::ROOT_CONVERSATION_ID), self::RUN_TOKEN_OF_THE_WORKER));
        self::assertFalse($runClaimsService->releaseRun($this->buildConversation(self::ROOT_CONVERSATION_ID), self::RUN_TOKEN_OF_THE_WORKER, AIConversationRunState::FAILED));
        self::assertTrue($this->isClaimFencedWriteRefused(self::ROOT_CONVERSATION_ID, self::RUN_TOKEN_OF_THE_WORKER));
        $lateOutcomeOfTheCall = new AIConversationMessage();
        $lateOutcomeOfTheCall->id = 9002;
        $lateOutcomeOfTheCall->toolCall = $this->getMessagesService()->findStoredDelegateCallRow(9002)?->toolCall;
        self::assertNotNull($lateOutcomeOfTheCall->toolCall);
        $lateOutcomeOfTheCall->toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $lateOutcomeOfTheCall->toolCall->result = 'sent';
        self::assertFalse($this->getMessagesService()->writeToolCallOutcomeIfLeaseHeld($lateOutcomeOfTheCall, 'lease-of-the-call'), 'the outcome of a call that ran on is refused');
        self::assertSame(AIConversationRunState::IDLE, $this->findStoredConversation(self::ROOT_CONVERSATION_ID)['runState']);

        // a second stop finds a conversation at rest
        self::assertFalse($runClaimsService->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)));
        self::assertCount(8, $this->findStoredMessageRowsInOrder(self::ROOT_CONVERSATION_ID));
        self::assertSame([AIConversationRealtimeSignalService::STATUS_IDLE], $this->recordingRealtimeSignalService->publishedRunStatuses);

        // no recovery pass selects the stopped conversation
        self::assertSame([], $this->getConversationsService()->findConversationIdsOwingContinuations(0));
        self::assertSame([], $this->getConversationsService()->findConversationIdsWithInboundLeftIdle(60, 50, 3600));
        self::assertSame([], $this->getConversationsService()->findStuckConversationIds(0, 3600));
        self::assertSame([], $this->getConversationsService()->findConversationIdsOwingReports());
    }

    public function testAStopOfAConversationAtRestWritesNothing(): void
    {
        // answered and at rest
        $this->insertConversationOfThisEnvironment(['id' => 101, 'runState' => AIConversationRunState::IDLE]);
        $this->insertTextRow(9100, 101, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertTextRow(9101, 101, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_AGENT);
        // ended
        $this->insertConversationOfThisEnvironment(['id' => 102, 'runState' => AIConversationRunState::COMPLETED]);
        $this->insertTextRow(9200, 102, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        // nothing was asked of the agent yet
        $this->insertConversationOfThisEnvironment(['id' => 103, 'runState' => AIConversationRunState::IDLE]);
        // the conversation of a sub-agent: stopped with the turn of its root, never alone
        $this->insertConversationOfThisEnvironment(['id' => self::ROOT_CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
        $this->insertToolCallRow(9001, 0, ['toolCallId' => 'call_d', 'name' => 'delegate', 'status' => AIConversationMessage::STATUS_COMPLETED]);
        $this->insertConversationOfThisEnvironment([
            'id' => 201,
            'rootConversationId' => self::ROOT_CONVERSATION_ID,
            'delegatedFromMessageId' => 9001,
            'runState' => AIConversationRunState::RUNNING,
            'runToken' => 'token-of-the-sub-agent',
        ]);
        $this->insertTextRow(9300, 201, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_AGENT);
        $runClaimsService = $this->getRunClaimsService();
        $storedBefore = [
            101 => $this->findStoredConversation(101),
            102 => $this->findStoredConversation(102),
            103 => $this->findStoredConversation(103),
            201 => $this->findStoredConversation(201),
        ];

        foreach (array_keys($storedBefore) as $conversationId) {
            self::assertFalse($runClaimsService->stopLiveTurn($this->buildConversation($conversationId)), 'conversation ' . $conversationId);
        }
        self::assertFalse($runClaimsService->stopLiveTurn($this->buildConversation(999)), 'a row that does not exist');

        foreach ($storedBefore as $conversationId => $storedConversationBefore) {
            self::assertSame($storedConversationBefore, $this->findStoredConversation($conversationId), 'conversation ' . $conversationId . ' is as it was');
        }
        self::assertCount(2, $this->findStoredMessageRowsInOrder(101));
        self::assertCount(1, $this->findStoredMessageRowsInOrder(102));
        self::assertCount(0, $this->findStoredMessageRowsInOrder(103));
        self::assertCount(1, $this->findStoredMessageRowsInOrder(201));
        self::assertSame([], $this->recordingRealtimeSignalService->publishedRunStatuses);
        self::assertSame([], $this->findStoredTurnEndEvents(101));
        self::assertFalse($this->getDatabaseConnection()->isTransactionActive());
    }

    public function testAStoppedTurnNoWorkerHadTakenIsNeverDrivenAndTheNextOwnerMessageStartsATurn(): void
    {
        // an owner message whose turn failed once and is owed again: no worker holds it
        $this->insertConversationOfThisEnvironment([
            'id' => self::ROOT_CONVERSATION_ID,
            'runState' => AIConversationRunState::IDLE,
            'agentTurnOwedAt' => $this->formatMomentSecondsAgo(300),
            'lastInboundMessageAt' => $this->formatMomentSecondsAgo(300),
            'runHeartbeatAt' => $this->formatMomentSecondsAgo(400),
            'resumeAttempts' => 1,
        ]);
        $this->insertTextRow(9000, self::ROOT_CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $conversationsService = $this->getConversationsService();
        $messagesService = $this->getMessagesService();
        $runClaimsService = $this->getRunClaimsService();
        self::assertSame([self::ROOT_CONVERSATION_ID], $conversationsService->findConversationIdsOwingContinuations(60), 'owed before the stop');

        self::assertTrue($runClaimsService->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)));

        self::assertSame([], $conversationsService->findConversationIdsOwingContinuations(0));
        self::assertSame([], $conversationsService->findConversationIdsWithInboundLeftIdle(60, 50, 3600));
        self::assertSame([], $conversationsService->findStuckConversationIds(0, 3600));
        $stoppedConversation = $conversationsService->find(self::ROOT_CONVERSATION_ID, false);
        self::assertInstanceOf(AIConversation::class, $stoppedConversation);
        self::assertFalse($stoppedConversation->isClosed(), 'the owner keeps the conversation');
        $stoppedConversation->messages = $messagesService->findContextTailMessages($stoppedConversation);
        self::assertFalse($stoppedConversation->hasUnansweredInboundMessage(), 'the resume derive finds no work');
        self::assertTrue($stoppedConversation->messages->isNewestWireMessageFinalAssistantText());
        self::assertFalse($conversationsService->retryUnansweredTurn($conversationsService->find(self::ROOT_CONVERSATION_ID, false)), 'nothing to retry');
        /** @var AIConversationDelegationBatchesService $aIConversationDelegationBatchesService */
        $aIConversationDelegationBatchesService = DDDService::instance()->getService(AIConversationDelegationBatchesService::class);
        $resumeDiagnosis = AIConversationResumeDiagnosis::buildFor($conversationsService->find(self::ROOT_CONVERSATION_ID, false), $aIConversationDelegationBatchesService);
        self::assertFalse($resumeDiagnosis->wouldDrive(), 'the diagnosis says no resume is owed');
        self::assertFalse($resumeDiagnosis->hasUnsettledBatch);
        self::assertStringContainsString('Verdict: no work on re-derive', $resumeDiagnosis->toLlmMarkdown());
        self::assertSame(AIConversationRunState::IDLE, $this->findStoredConversation(self::ROOT_CONVERSATION_ID)['runState']);

        // the owner writes on: the message lands above the final row of the stop and owes a turn a worker can claim
        $nextOwnerMessage = new AIConversationMessage();
        $nextOwnerMessage->aiConversationId = self::ROOT_CONVERSATION_ID;
        $nextOwnerMessage->role = AIConversationMessage::ROLE_USER;
        $nextOwnerMessage->authorType = AIConversationMessage::AUTHOR_USER;
        $nextOwnerMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $nextOwnerMessage->message = 'go on with the second half';
        $messagesService->persistInboundRowIndexSafe($this->buildConversation(self::ROOT_CONVERSATION_ID), $nextOwnerMessage);
        self::assertSame(2, $nextOwnerMessage->indexInConversation);
        $continuedConversation = $conversationsService->find(self::ROOT_CONVERSATION_ID, false);
        $continuedConversation->messages = $messagesService->findContextTailMessages($continuedConversation);
        self::assertTrue($continuedConversation->hasUnansweredInboundMessage());
        $wireTexts = [];
        foreach ($continuedConversation->messages->getElements() as $message) {
            $wireTexts[] = ($message->role ?? '') . ': ' . ($message->message ?? '');
        }
        self::assertSame(
            [
                AIConversationMessage::ROLE_USER . ': text of row 9000',
                AIConversationMessage::ROLE_ASSISTANT . ': ' . AIConversationRunClaimsService::STOPPED_BEFORE_ANY_STEP_REPLY,
                AIConversationMessage::ROLE_USER . ': go on with the second half',
            ],
            $wireTexts,
            'the model reads that the turn before was stopped — neutrally: no step of it had run'
        );
        self::assertTrue($runClaimsService->claimRun($this->buildConversation(self::ROOT_CONVERSATION_ID), 'token-of-the-next-turn'));
    }

    public function testAStopCancelsTheUnfinishedSubAgentsAndNoGroupOfThemResumesTheConversation(): void
    {
        $this->insertConversationOfThisEnvironment([
            'id' => self::ROOT_CONVERSATION_ID,
            'runState' => AIConversationRunState::AWAITING_DELEGATES,
            'runHeartbeatAt' => $this->formatMomentSecondsAgo(30),
            'lastInboundMessageAt' => $this->formatMomentSecondsAgo(120),
        ]);
        $this->insertTextRow(9000, self::ROOT_CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        // a sub-agent with a record and a deadline row of its run
        $this->insertToolCallRow(9001, 1, ['toolCallId' => 'call_d1', 'name' => 'delegate', 'status' => AIConversationMessage::STATUS_COMPLETED], [
            'delegationResults' => json_encode(['subAgent' => [
                'number' => 1,
                'childConversationId' => 201,
                'currentRunNumber' => 1,
                'runs' => ['1' => ['runNumber' => 1, 'status' => DelegationSubAgentRun::STATUS_RUNNING, 'queuedAt' => '2026-03-04 05:00:00', 'startedAt' => '2026-03-04 05:00:05']],
            ]]),
        ]);
        $this->insertDeadline(301, ['spawnedByMessageId' => 9001, 'delegateWakeCondition' => AIConversationDelegationResumeCondition::ALL]);
        $this->insertChild(201, 9001, 301, AIConversationRunState::RUNNING, 'token-of-the-sub-agent');
        // a group written before sub-agent records existed: its call row holds no record
        $this->insertToolCallRow(9002, 2, ['toolCallId' => 'call_d2', 'name' => 'delegate', 'status' => AIConversationMessage::STATUS_RUNNING]);
        $this->insertDeadline(302, ['delegateWakeCondition' => AIConversationDelegationResumeCondition::ALL]);
        $this->insertChild(202, 9002, 302, AIConversationRunState::QUEUED, null);
        $runClaimsService = $this->getRunClaimsService();
        /** @var AIConversationDelegationBatchesService $aIConversationDelegationBatchesService */
        $aIConversationDelegationBatchesService = DDDService::instance()->getService(AIConversationDelegationBatchesService::class);
        self::assertTrue($aIConversationDelegationBatchesService->hasUnfinishedBatchForParent(self::ROOT_CONVERSATION_ID));

        self::assertTrue($runClaimsService->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)));

        self::assertSame(AIConversationRunState::IDLE, $this->findStoredConversation(self::ROOT_CONVERSATION_ID)['runState']);
        $cancelledSubAgent = $this->findStoredConversation(201);
        self::assertSame(AIConversationRunState::CANCELLED, $cancelledSubAgent['runState']);
        self::assertNull($cancelledSubAgent['runToken'], 'the sub-agent loses its claim at its next heartbeat');
        self::assertSame(AIConversationRunState::CANCELLED, $this->findStoredConversation(202)['runState']);
        $storedRows = $this->findStoredMessageRowsInOrder(self::ROOT_CONVERSATION_ID);
        $storedRun = json_decode((string)$storedRows[1]['delegationResults'], true)['subAgent']['runs']['1'];
        self::assertSame(DelegationSubAgentRun::STATUS_CANCELLED, $storedRun['status']);
        self::assertSame(DelegationSubAgentRun::FAILURE_REASON_CANCELLED_BY_OWNER, $storedRun['failureReason']);
        self::assertArrayHasKey('reportedToParentAt', $storedRun, 'no notification of this run end is owed');
        self::assertSame(AIConversationMessage::STATUS_CANCELLED, $this->decodeToolCall($storedRows[2])['status']);
        self::assertSame(AIConversationRunClaimsService::STOPPED_BY_OWNER_REPLY, $storedRows[3]['message']);
        foreach ([301, 302] as $deadlineId) {
            $storedDeadline = $this->findStoredRow(DBAIConversationDelegationBatchModel::getTableName(), $deadlineId);
            self::assertNotNull($storedDeadline['settledAt'], 'group ' . $deadlineId . ' has ended');
            self::assertNotNull($storedDeadline['foldedAt'], 'group ' . $deadlineId . ' is read');
        }
        self::assertFalse($aIConversationDelegationBatchesService->hasUnfinishedBatchForParent(self::ROOT_CONVERSATION_ID));
        self::assertNull($aIConversationDelegationBatchesService->findOldestBatchIdWithUnreadChildResultsForParent(self::ROOT_CONVERSATION_ID));
        self::assertFalse($runClaimsService->isTurnStillUnderwayWhileIdle($this->buildConversation(self::ROOT_CONVERSATION_ID)));
        self::assertFalse($runClaimsService->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)), 'nothing is left to stop');
        self::assertSame([AIConversationRealtimeSignalService::STATUS_IDLE], $this->recordingRealtimeSignalService->publishedRunStatuses);
    }

    public function testASentenceAPhoneCallLeftBehindIsNoTurnAStopCouldEnd(): void
    {
        // conversation 32871: the caller spoke, the line broke before the voice model handed the request on
        $this->insertConversationOfThisEnvironment(['id' => self::ROOT_CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
        $this->insertTextRow(9000, self::ROOT_CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertTextRow(9001, self::ROOT_CONVERSATION_ID, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT);
        $this->insertSignalRow(9002, 2, PhoneConversationSignalSource::PHONE_CALL_STARTED->value, AIConversationMessage::STATUS_COMPLETED);
        $this->insertTextRow(9003, self::ROOT_CONVERSATION_ID, 3, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertSignalRow(9004, 4, PhoneConversationSignalSource::PHONE_CALL_ENDED->value, AIConversationMessage::STATUS_COMPLETED);
        $runClaimsService = $this->getRunClaimsService();
        $storedBefore = $this->findStoredConversation(self::ROOT_CONVERSATION_ID);

        self::assertTrue($runClaimsService->isNewestOwnerTextLeftBehindByEndedCall($this->buildConversation(self::ROOT_CONVERSATION_ID)));
        self::assertFalse($runClaimsService->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)), 'nothing runs');
        self::assertFalse($runClaimsService->cancelLiveRun($this->buildConversation(self::ROOT_CONVERSATION_ID)), 'nothing runs that a cancel could end');

        self::assertSame($storedBefore, $this->findStoredConversation(self::ROOT_CONVERSATION_ID));
        self::assertCount(5, $this->findStoredMessageRowsInOrder(self::ROOT_CONVERSATION_ID), 'no "stopped at your request" row');
        self::assertSame([], $this->findStoredTurnEndEvents(self::ROOT_CONVERSATION_ID));
        self::assertSame([], $this->recordingRealtimeSignalService->publishedRunStatuses);
        self::assertSame([], $this->getConversationsService()->findConversationIdsOwingContinuations(0), 'no recovery pass answers it either');
        self::assertSame([], $this->getConversationsService()->findConversationIdsWithInboundLeftIdle(60, 50, 3600));
    }

    public function testATextTypedAfterTheCallIsAnOwnerTextLikeAnyOther(): void
    {
        $this->insertConversationOfThisEnvironment(['id' => self::ROOT_CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
        $this->insertSignalRow(9000, 0, PhoneConversationSignalSource::PHONE_CALL_STARTED->value, AIConversationMessage::STATUS_COMPLETED);
        $this->insertTextRow(9001, self::ROOT_CONVERSATION_ID, 1, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertSignalRow(9002, 2, PhoneConversationSignalSource::PHONE_CALL_ENDED->value, AIConversationMessage::STATUS_COMPLETED);
        $this->insertTextRow(9003, self::ROOT_CONVERSATION_ID, 3, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $runClaimsService = $this->getRunClaimsService();

        self::assertFalse($runClaimsService->isNewestOwnerTextLeftBehindByEndedCall($this->buildConversation(self::ROOT_CONVERSATION_ID)));
        self::assertTrue($runClaimsService->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)));

        $storedRows = $this->findStoredMessageRowsInOrder(self::ROOT_CONVERSATION_ID);
        self::assertCount(5, $storedRows);
        self::assertSame(AIConversationRunClaimsService::STOPPED_BEFORE_ANY_STEP_REPLY, $storedRows[4]['message'], 'stopped before any step: no "at your request"');
        self::assertSame(AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER, $storedRows[4]['signalSource']);
        self::assertFalse($runClaimsService->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)), 'a second stop finds the turn ended');
    }

    public function testAStopOfATurnThatOnlyCalledTheModelKeepsTheTextOfAStoppedStep(): void
    {
        $this->insertConversationOfThisEnvironment([
            'id' => self::ROOT_CONVERSATION_ID,
            'runState' => AIConversationRunState::RUNNING,
            'runToken' => self::RUN_TOKEN_OF_THE_WORKER,
            'runHeartbeatAt' => $this->formatMomentSecondsAgo(5),
        ]);
        $this->insertTextRow(9000, self::ROOT_CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        // a model call booked on a row of its own (a reasoning step without a tool call)
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => 9001,
            'aiConversationId' => self::ROOT_CONVERSATION_ID,
            'indexInConversation' => 1,
            'messageType' => AIConversationMessage::MESSAGE_SIGNAL,
            'role' => AIConversationMessage::ROLE_SYSTEM,
            'message' => 'a nudge of the loop',
            'signalSource' => AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME,
            'status' => AIConversationMessage::STATUS_COMPLETED,
            'inputTokens' => 1200,
        ]);

        self::assertTrue($this->getRunClaimsService()->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)));

        self::assertSame(AIConversationRunClaimsService::STOPPED_BY_OWNER_REPLY, $this->findStoredMessageRowsInOrder(self::ROOT_CONVERSATION_ID)[2]['message']);
    }

    /**
     * A stop ends the conversation's unreported background jobs in its transaction: a running job is CANCELLED, a job
     * that ended and still saves keeps its end state, both are stamped reported with TURN_STOP (so the end that races
     * the stop writes no notification), a job reported before is untouched; the work of the running job is cancelled
     * after the commit, and no notification row is written.
     */
    public function testAStopStampsTheRunningAndTheEndingJobsAndCancelsTheRunningWorkAfterTheCommit(): void
    {
        $this->insertConversationOfThisEnvironment([
            'id' => self::ROOT_CONVERSATION_ID,
            'runState' => AIConversationRunState::RUNNING,
            'runToken' => self::RUN_TOKEN_OF_THE_WORKER,
            'runHeartbeatAt' => $this->formatMomentSecondsAgo(20),
            'lastInboundMessageAt' => $this->formatMomentSecondsAgo(200),
        ]);
        $this->insertTextRow(9000, self::ROOT_CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertBackgroundJob(301, AgentBackgroundJob::STATE_RUNNING);
        $this->insertBackgroundJob(302, AgentBackgroundJob::STATE_SUCCEEDED, ['endedAt' => $this->formatMomentSecondsAgo(2)]);
        $this->insertBackgroundJob(303, AgentBackgroundJob::STATE_FAILED, [
            'endedAt' => $this->formatMomentSecondsAgo(60),
            'reportedAt' => $this->formatMomentSecondsAgo(50),
            'reportKind' => AgentBackgroundJob::REPORT_KIND_NOTIFICATION,
        ]);

        self::assertTrue($this->getRunClaimsService()->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)));

        $backgroundJobTableName = DBAgentBackgroundJobModel::getTableName();
        $stoppedJob = $this->findStoredRow($backgroundJobTableName, 301);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $stoppedJob['state']);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_TURN_STOP, $stoppedJob['reportKind']);
        self::assertNotNull($stoppedJob['reportedAt']);
        self::assertNotNull($stoppedJob['endedAt']);
        self::assertNull($stoppedJob['nextCheckAt']);
        $endingJob = $this->findStoredRow($backgroundJobTableName, 302);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $endingJob['state'], 'a job that ended keeps its end');
        self::assertSame(AgentBackgroundJob::REPORT_KIND_TURN_STOP, $endingJob['reportKind'], 'its notification loses the compare on reportedAt');
        $reportedJob = $this->findStoredRow($backgroundJobTableName, 303);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_NOTIFICATION, $reportedJob['reportKind'], 'a reported job is untouched');
        self::assertSame(['cancel:301'], $this->recordingBackgroundJobProvider->calls, 'only the running work is cancelled');
        self::assertFalse($this->getDatabaseConnection()->isTransactionActive(), 'the cancel ran after the commit');

        $storedRows = $this->findStoredMessageRowsInOrder(self::ROOT_CONVERSATION_ID);
        self::assertCount(2, $storedRows, 'the final row of the stop, no notification row of a job');
        self::assertFalse($this->getAgentBackgroundJobNotificationsService()->notifyRootOfJobEnd($this->findBackgroundJob(302)), 'the late end writes nothing');
        self::assertCount(2, $this->findStoredMessageRowsInOrder(self::ROOT_CONVERSATION_ID));
    }

    /** A conversation at rest whose turn waits only for a background job is a turn a stop can end. */
    public function testAConversationAtRestWithARunningJobIsStoppable(): void
    {
        $this->insertConversationOfThisEnvironment([
            'id' => self::ROOT_CONVERSATION_ID,
            'runState' => AIConversationRunState::IDLE,
            'lastInboundMessageAt' => $this->formatMomentSecondsAgo(200),
        ]);
        $this->insertTextRow(9000, self::ROOT_CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertTextRow(9001, self::ROOT_CONVERSATION_ID, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT);
        $this->insertBackgroundJob(301, AgentBackgroundJob::STATE_RUNNING);
        $runClaimsService = $this->getRunClaimsService();

        self::assertTrue($runClaimsService->isTurnStillUnderwayWhileIdle($this->buildConversation(self::ROOT_CONVERSATION_ID)));
        self::assertTrue($runClaimsService->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)));

        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $this->findStoredRow(DBAgentBackgroundJobModel::getTableName(), 301)['state']);
        self::assertSame(['cancel:301'], $this->recordingBackgroundJobProvider->calls);
        self::assertFalse($runClaimsService->isTurnStillUnderwayWhileIdle($this->buildConversation(self::ROOT_CONVERSATION_ID)), 'nothing wakes it any more');
        self::assertFalse($runClaimsService->stopLiveTurn($this->buildConversation(self::ROOT_CONVERSATION_ID)), 'a second stop is a no-op');
    }

    /** A job end that waits for the conversation's turn keeps an idle turn underway; one without resume does not. */
    public function testAWaitingJobEndKeepsTheTurnUnderwayAndOneWithoutResumeDoesNot(): void
    {
        $this->insertConversationOfThisEnvironment([
            'id' => self::ROOT_CONVERSATION_ID,
            'runState' => AIConversationRunState::IDLE,
            'lastInboundMessageAt' => $this->formatMomentSecondsAgo(200),
        ]);
        $this->insertTextRow(9000, self::ROOT_CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertTextRow(9001, self::ROOT_CONVERSATION_ID, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT);
        $this->insertSignalRow(9002, 2, AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_WITHOUT_RESUME, AIConversationMessage::STATUS_PENDING);
        $runClaimsService = $this->getRunClaimsService();
        self::assertFalse($runClaimsService->isTurnStillUnderwayWhileIdle($this->buildConversation(self::ROOT_CONVERSATION_ID)));

        $this->insertSignalRow(9003, 3, AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED, AIConversationMessage::STATUS_PENDING);
        self::assertTrue($runClaimsService->isTurnStillUnderwayWhileIdle($this->buildConversation(self::ROOT_CONVERSATION_ID)));
    }

    /** The cancel closes the conversation and ends its jobs in the same transaction, the running work after the commit. */
    public function testACancelStampsTheJobsWithRunCancel(): void
    {
        $this->insertConversationOfThisEnvironment([
            'id' => self::ROOT_CONVERSATION_ID,
            'runState' => AIConversationRunState::RUNNING,
            'runToken' => self::RUN_TOKEN_OF_THE_WORKER,
            'runHeartbeatAt' => $this->formatMomentSecondsAgo(20),
        ]);
        $this->insertBackgroundJob(301, AgentBackgroundJob::STATE_RUNNING);

        self::assertTrue($this->getRunClaimsService()->cancelLiveRun($this->buildConversation(self::ROOT_CONVERSATION_ID)));

        $cancelledJob = $this->findStoredRow(DBAgentBackgroundJobModel::getTableName(), 301);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $cancelledJob['state']);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_RUN_CANCEL, $cancelledJob['reportKind']);
        self::assertSame(['cancel:301'], $this->recordingBackgroundJobProvider->calls);
        self::assertSame(AIConversationRunState::CANCELLED, $this->findStoredConversation(self::ROOT_CONVERSATION_ID)['runState']);
    }

    /** The owner's delete ends the jobs (CONVERSATION_DELETED); a later end writes no row into the deleted conversation. */
    public function testADeleteStampsTheJobsAndALaterEndWritesNothing(): void
    {
        $this->insertConversationOfThisEnvironment([
            'id' => self::ROOT_CONVERSATION_ID,
            'runState' => AIConversationRunState::IDLE,
        ]);
        $this->insertTextRow(9000, self::ROOT_CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertBackgroundJob(301, AgentBackgroundJob::STATE_RUNNING);
        $conversation = $this->buildConversation(self::ROOT_CONVERSATION_ID);
        $conversation->runState = AIConversationRunState::IDLE;

        $this->getConversationsService()->deleteByOwner($conversation);

        $deletedJob = $this->findStoredRow(DBAgentBackgroundJobModel::getTableName(), 301);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $deletedJob['state']);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_CONVERSATION_DELETED, $deletedJob['reportKind']);
        self::assertSame(['cancel:301'], $this->recordingBackgroundJobProvider->calls);
        self::assertNotNull($this->findStoredConversation(self::ROOT_CONVERSATION_ID)['deletedAt']);
        self::assertFalse($this->getAgentBackgroundJobNotificationsService()->notifyRootOfJobEnd($this->findBackgroundJob(301)));
        self::assertCount(1, $this->findStoredMessageRowsInOrder(self::ROOT_CONVERSATION_ID), 'no row in the deleted conversation');
    }

    /** The idle finalize leaves a conversation with an unreported background job alone and finalizes it once the end is reported. */
    public function testTheIdleFinalizeWaitsForTheUnreportedJobs(): void
    {
        $this->insertConversationOfThisEnvironment([
            'id' => self::ROOT_CONVERSATION_ID,
            'runState' => AIConversationRunState::IDLE,
            'lastInboundMessageAt' => $this->formatMomentSecondsAgo(7200),
        ]);
        $this->insertBackgroundJob(301, AgentBackgroundJob::STATE_RUNNING);
        $conversationsService = $this->getConversationsService();

        self::assertSame(0, $conversationsService->countIdleConversationsToFinalize(60));
        self::assertSame(0, $conversationsService->markIdleConversationsFinalized(60));
        self::assertNull($this->findStoredConversation(self::ROOT_CONVERSATION_ID)['finalizedAt']);

        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . DBAgentBackgroundJobModel::getTableName() . '` SET `reportedAt` = :reportedAt, `state` = :succeeded WHERE `id` = 301',
            ['reportedAt' => $this->formatMomentSecondsAgo(10), 'succeeded' => AgentBackgroundJob::STATE_SUCCEEDED]
        );
        self::assertSame(1, $conversationsService->countIdleConversationsToFinalize(60));
        self::assertSame(1, $conversationsService->markIdleConversationsFinalized(60));
        self::assertNotNull($this->findStoredConversation(self::ROOT_CONVERSATION_ID)['finalizedAt']);
    }

    /** The resume diagnosis names an unreported background job of the root. */
    public function testTheResumeDiagnosisNamesAnUnreportedJob(): void
    {
        $this->insertConversationOfThisEnvironment(['id' => self::ROOT_CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
        $this->insertTextRow(9000, self::ROOT_CONVERSATION_ID, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        $this->insertBackgroundJob(301, AgentBackgroundJob::STATE_RUNNING);
        /** @var AIConversationDelegationBatchesService $aIConversationDelegationBatchesService */
        $aIConversationDelegationBatchesService = DDDService::instance()->getService(AIConversationDelegationBatchesService::class);
        $conversation = $this->getConversationsService()->find(self::ROOT_CONVERSATION_ID, false);

        self::assertTrue(AIConversationResumeDiagnosis::buildFor($conversation, $aIConversationDelegationBatchesService)->hasUnreportedBackgroundJob);
    }

    protected function getAgentBackgroundJobNotificationsService(): AgentBackgroundJobNotificationsService
    {
        /** @var AgentBackgroundJobNotificationsService $agentBackgroundJobNotificationsService */
        $agentBackgroundJobNotificationsService = DDDService::instance()->getService(AgentBackgroundJobNotificationsService::class);
        return $agentBackgroundJobNotificationsService;
    }

    protected function findBackgroundJob(int $agentBackgroundJobId): AgentBackgroundJob
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        /** @var AgentBackgroundJob $agentBackgroundJob */
        $agentBackgroundJob = $agentBackgroundJobsService->find($agentBackgroundJobId, false);
        return $agentBackgroundJob;
    }

    /**
     * A background job of the root conversation, started by it, of the recording provider's kind.
     *
     * @param array<string, mixed> $columnValues Columns that differ from a running job
     */
    protected function insertBackgroundJob(int $agentBackgroundJobId, string $state, array $columnValues = []): void
    {
        $this->insertRow(DBAgentBackgroundJobModel::getTableName(), $columnValues + [
            'id' => $agentBackgroundJobId,
            'rootConversationId' => self::ROOT_CONVERSATION_ID,
            'startedByConversationId' => self::ROOT_CONVERSATION_ID,
            'accountId' => 1,
            'kind' => $this->recordingBackgroundJobProvider->kind,
            'reference' => 'reference-' . $agentBackgroundJobId,
            'label' => 'job ' . $agentBackgroundJobId,
            'state' => $state,
            'delivery' => AgentBackgroundJob::DELIVERY_RESUME,
            'startedAt' => $this->formatMomentSecondsAgo(120),
            'deadlineAt' => (new DateTime())->modify('+600 seconds')->format('Y-m-d H:i:s'),
            'nextCheckAt' => $state === AgentBackgroundJob::STATE_RUNNING ? (new DateTime())->modify('+30 seconds')->format('Y-m-d H:i:s') : null,
            'checkCount' => 0,
        ]);
    }

    protected function getRunClaimsService(): AIConversationRunClaimsService
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        return $aIConversationRunClaimsService;
    }

    protected function getMessagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }

    protected function getConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        return $aIConversationsService;
    }

    /** A conversation object that names the stored row `$conversationId` and nothing else. */
    protected function buildConversation(int $conversationId): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = $conversationId;
        return $conversation;
    }

    /** Whether a message write of a worker that holds `$runToken` is refused for a lost claim. */
    protected function isClaimFencedWriteRefused(int $conversationId, string $runToken): bool
    {
        $messagesService = $this->getMessagesService();
        try {
            $writeScope = $messagesService->openClaimFencedWrite($this->buildConversation($conversationId), $runToken);
        } catch (AgentRunClaimLostException) {
            return true;
        }
        $messagesService->commitClaimFencedWrite($writeScope);
        return false;
    }

    /** The moment `$seconds` before now as the database stores it. */
    protected function formatMomentSecondsAgo(int $seconds): string
    {
        return (new DateTime())->modify('-' . $seconds . ' seconds')->format('Y-m-d H:i:s');
    }

    /**
     * A conversation stamped with the environment this process runs in.
     *
     * @param array<string, mixed> $columnValues
     */
    protected function insertConversationOfThisEnvironment(array $columnValues): void
    {
        $this->insertRow(
            DBAIConversationModel::getTableName(),
            $columnValues + ['agentWorkingState' => json_encode(['environment' => AIConversationsService::currentEnvironment()])]
        );
    }

    protected function insertTextRow(int $messageId, int $conversationId, int $indexInConversation, string $role, string $authorType): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => $role,
            'authorType' => $authorType,
            'message' => 'text of row ' . $messageId,
        ]);
    }

    /**
     * A tool-call row of the root conversation.
     *
     * @param array<string, mixed> $storedToolCall The `toolCall` document of the row
     * @param array<string, mixed> $columnValues Further columns of the row
     */
    protected function insertToolCallRow(int $messageId, int $indexInConversation, array $storedToolCall, array $columnValues = []): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), $columnValues + [
            'id' => $messageId,
            'aiConversationId' => self::ROOT_CONVERSATION_ID,
            'indexInConversation' => $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_TOOL_CALL,
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'authorType' => AIConversationMessage::AUTHOR_ASSISTANT,
            'message' => '',
            'toolCall' => json_encode($storedToolCall, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    protected function insertSignalRow(int $messageId, int $indexInConversation, string $signalSource, string $status): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => self::ROOT_CONVERSATION_ID,
            'indexInConversation' => $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_SIGNAL,
            'role' => AIConversationMessage::ROLE_SYSTEM,
            'message' => 'a signal',
            'signalSource' => $signalSource,
            'status' => $status,
        ]);
    }

    /**
     * A group row of sub-agents of the root conversation (the deadline row of one sub-agent run, or a group written
     * before sub-agent records existed).
     *
     * @param array<string, mixed> $columnValues Columns that differ from a plain row
     */
    protected function insertDeadline(int $deadlineId, array $columnValues = []): void
    {
        $this->insertRow(DBAIConversationDelegationBatchModel::getTableName(), $columnValues + [
            'id' => $deadlineId,
            'parentConversationId' => self::ROOT_CONVERSATION_ID,
            'expectedDelegationCount' => 1,
        ]);
    }

    protected function insertChild(int $childConversationId, int $delegateCallMessageId, int $deadlineId, string $runState, ?string $runToken): void
    {
        $this->insertConversationOfThisEnvironment([
            'id' => $childConversationId,
            'rootConversationId' => self::ROOT_CONVERSATION_ID,
            'delegatedFromMessageId' => $delegateCallMessageId,
            'delegationBatchId' => $deadlineId,
            'runState' => $runState,
            'runToken' => $runToken,
        ]);
    }

    /** @return array<string, mixed> */
    protected function findStoredConversation(int $conversationId): array
    {
        $storedConversation = $this->findStoredRow(DBAIConversationModel::getTableName(), $conversationId);
        self::assertNotNull($storedConversation, 'conversation ' . $conversationId . ' is stored');
        return $storedConversation;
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

    /** @return array<int, array<string, mixed>> The stored `turnEnd` events of the conversation, oldest first */
    protected function findStoredTurnEndEvents(int $conversationId): array
    {
        $sqlDialect = $this->getSqlDialect();
        return $this->getDatabaseConnection()->fetchAllAssociative(
            'SELECT * FROM ' . $sqlDialect->quote(DBAIConversationTurnEventModel::getTableName())
            . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ? AND ' . $sqlDialect->quote('kind') . ' = ? ORDER BY ' . $sqlDialect->quote('id') . ' ASC',
            [$conversationId, AIConversationTurnEvent::KIND_TURN_END]
        );
    }

    /**
     * @param array<string, mixed> $storedMessageRow
     * @return array<string, mixed> The `toolCall` document of a stored message row
     */
    protected function decodeToolCall(array $storedMessageRow): array
    {
        self::assertIsString($storedMessageRow['toolCall'], 'the row carries a tool call');
        return json_decode($storedMessageRow['toolCall'], true, 512, JSON_THROW_ON_ERROR);
    }
}
