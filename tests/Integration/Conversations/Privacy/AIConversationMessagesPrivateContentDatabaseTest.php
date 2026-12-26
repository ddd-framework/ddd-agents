<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateTool;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;

/**
 * The raw statements of {@see AIConversationMessagesService} over the content columns of a PRIVATE conversation, on
 * both engines: the tool call's result, the sub-agent record's texts and the signal texts are stored encoded (the
 * stored row holds no plain marker text), the guards on status, lease and run number still work, the readers return
 * the plain texts, and a locked conversation is skipped without a plain fallback. An open conversation keeps its
 * texts as they are.
 */
class AIConversationMessagesPrivateContentDatabaseTest extends DatabaseTestCase
{
    protected const int PRIVATE_CONVERSATION_ID = 100;

    protected const int OPEN_CONVERSATION_ID = 200;

    protected const string MARKER_TEXT = 'zebra-secret-marker';

    protected ReversibleAIConversationContentCodecService $contentCodec;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->contentCodec = new ReversibleAIConversationContentCodecService();
        $this->replaceService(AIConversationContentCodecService::class, $this->contentCodec);
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::PRIVATE_CONVERSATION_ID,
            'contextRetentionSettings' => json_encode(['isContentPrivate' => true], JSON_THROW_ON_ERROR),
        ]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::OPEN_CONVERSATION_ID]);
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        AIConversationMessagesService::forgetClaimFencedWriteStateForNewJob();
        $connection = $this->getDatabaseConnection();
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
    }

    public function testTheOutcomeOfAToolCallOfAPrivateConversationIsStoredEncodedAndReadBackPlain(): void
    {
        $messagesService = $this->getMessagesService();
        $this->insertToolCallRow(601, self::PRIVATE_CONVERSATION_ID, 1, ['toolCallId' => 'call_1', 'name' => 'readPage', 'status' => AIConversationMessage::STATUS_PENDING]);
        $this->insertToolCallRow(701, self::OPEN_CONVERSATION_ID, 1, ['toolCallId' => 'call_1', 'name' => 'readPage', 'status' => AIConversationMessage::STATUS_PENDING]);

        foreach ([601, 701] as $messageId) {
            self::assertTrue($messagesService->claimToolCallExecutionLease($messageId, 'lease'));
            self::assertTrue($messagesService->writeToolCallOutcomeIfLeaseHeld($this->buildExecutedCallMessage($messageId), 'lease'));
        }

        $privateRow = $this->findStoredRow(DBAIConversationMessageModel::getTableName(), 601);
        self::assertStringNotContainsString(self::MARKER_TEXT, (string)$privateRow['toolCall']);
        $privateToolCall = json_decode((string)$privateRow['toolCall'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $privateToolCall['status'], 'the status stays plain for the guards');
        self::assertSame('readPage', $privateToolCall['name']);
        self::assertStringStartsWith(AIConversationContentCodecService::STORED_FORM_PREFIX, $privateToolCall['result']);
        self::assertSame('the page says ' . self::MARKER_TEXT, $messagesService->findPersistedToolCallOutcome(601)?->result);
        $composedViewResults = $messagesService->findToolCallResultsByToolCallIds($this->buildConversation(self::PRIVATE_CONVERSATION_ID), ['call_1']);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $composedViewResults[601]->status ?? null);

        $openToolCall = json_decode((string)$this->findStoredRow(DBAIConversationMessageModel::getTableName(), 701)['toolCall'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('the page says ' . self::MARKER_TEXT, $openToolCall['result'], 'an open conversation is unchanged');
    }

    public function testTheUnresolvedCallsOfAPrivateConversationEndWithAnEncodedResultAndALockedOneWithItsStatusOnly(): void
    {
        $messagesService = $this->getMessagesService();
        $this->insertToolCallRow(601, self::PRIVATE_CONVERSATION_ID, 1, ['toolCallId' => 'call_1', 'name' => 'readPage', 'status' => AIConversationMessage::STATUS_RUNNING]);
        $this->insertToolCallRow(602, self::PRIVATE_CONVERSATION_ID, 2, ['toolCallId' => 'call_2', 'name' => 'readPage', 'status' => AIConversationMessage::STATUS_PENDING]);

        self::assertSame(2, $messagesService->cancelUnresolvedToolCalls($this->buildConversation(self::PRIVATE_CONVERSATION_ID), 'stopped by ' . self::MARKER_TEXT));
        $storedToolCall = $this->findStoredJsonColumn(601, 'toolCall');
        self::assertSame(AIConversationMessage::STATUS_CANCELLED, $storedToolCall['status']);
        self::assertStringNotContainsString(self::MARKER_TEXT, (string)$this->findStoredRow(DBAIConversationMessageModel::getTableName(), 601)['toolCall']);
        self::assertSame('stopped by ' . self::MARKER_TEXT, $messagesService->findPersistedToolCallOutcome(601)?->result);

        $this->insertToolCallRow(603, self::PRIVATE_CONVERSATION_ID, 3, ['toolCallId' => 'call_3', 'name' => 'readPage', 'status' => AIConversationMessage::STATUS_RUNNING]);
        $this->contentCodec->lockedConversationIds = [self::PRIVATE_CONVERSATION_ID];
        self::assertSame(1, $messagesService->cancelUnresolvedToolCalls($this->buildConversation(self::PRIVATE_CONVERSATION_ID), 'stopped by ' . self::MARKER_TEXT));
        $lockedToolCall = $this->findStoredJsonColumn(603, 'toolCall');
        self::assertSame(AIConversationMessage::STATUS_CANCELLED, $lockedToolCall['status'], 'the stop is never refused');
        self::assertArrayNotHasKey('result', $lockedToolCall, 'no text is written plain');

        $this->insertToolCallRow(604, self::PRIVATE_CONVERSATION_ID, 4, ['toolCallId' => 'call_4', 'name' => 'readPage', 'status' => AIConversationMessage::STATUS_RUNNING]);
        self::assertSame(0, $messagesService->failToolCallsLeftUnresolvedByHungRun(self::PRIVATE_CONVERSATION_ID, 1), 'a locked conversation keeps its calls owed');
        self::assertSame(AIConversationMessage::STATUS_RUNNING, $this->findStoredJsonColumn(604, 'toolCall')['status']);
    }

    public function testTheSubAgentRecordOfAPrivateConversationKeepsItsGuardsAndStoresItsTextsEncoded(): void
    {
        $messagesService = $this->getMessagesService();
        $delegateCallMessageId = 501;
        $this->insertToolCallRow($delegateCallMessageId, self::PRIVATE_CONVERSATION_ID, 1, ['toolCallId' => 'call_d', 'name' => DelegateTool::NAME, 'status' => AIConversationMessage::STATUS_RUNNING]);
        $queuedAt = DateTime::fromString('2026-03-04 05:00:00');

        self::assertTrue($messagesService->writeSubAgentRecordOfSpawn($delegateCallMessageId, DelegationSubAgentRecord::fromStoredArray([
            'number' => 1,
            'label' => 'label ' . self::MARKER_TEXT,
            'childConversationId' => 201,
            'requestedByToolCallId' => 'call_d',
            'currentRunNumber' => 1,
            'runs' => ['1' => ['runNumber' => 1, 'status' => DelegationSubAgentRun::STATUS_QUEUED, 'queuedAt' => '2026-03-04 05:00:00']],
        ])));
        self::assertFalse($messagesService->writeSubAgentRecordOfSpawn($delegateCallMessageId, DelegationSubAgentRecord::fromStoredArray(['number' => 1])), 'the row carries a record');
        self::assertTrue($messagesService->writeSubAgentRunStarted($delegateCallMessageId, 1, $queuedAt), 'the run number and status stay plain for the guard');
        self::assertTrue($messagesService->writeSubAgentRunEnded(
            $delegateCallMessageId,
            DelegationSubAgentRun::ended(1, DelegationSubAgentRun::STATUS_COMPLETED, $queuedAt, 'verdict ' . self::MARKER_TEXT, null, null, 0.5)
        ));
        self::assertTrue($messagesService->stampSubAgentRunReportedToParent($delegateCallMessageId, 1, $queuedAt));
        self::assertTrue($messagesService->openSubAgentContinuationRunRecord(
            $delegateCallMessageId,
            DelegationSubAgentRun::continuation(2, DelegationSubAgentRun::CONTINUED_BY_PARENT, 'go on ' . self::MARKER_TEXT, $queuedAt)
        ));
        self::assertTrue($messagesService->claimSetEndReportOfRequest(self::PRIVATE_CONVERSATION_ID, 'call_d', $queuedAt), 'the producing call id stays plain');

        $storedColumn = (string)$this->findStoredRow(DBAIConversationMessageModel::getTableName(), $delegateCallMessageId)['delegationResults'];
        self::assertStringNotContainsString(self::MARKER_TEXT, $storedColumn);
        $storedRecord = json_decode($storedColumn, true, 512, JSON_THROW_ON_ERROR)['subAgent'];
        self::assertSame(2, $storedRecord['currentRunNumber']);
        self::assertSame(0.5, $storedRecord['runs']['1']['costInUsd']);

        $storedDelegateCallRow = $messagesService->findStoredDelegateCallRow($delegateCallMessageId);
        $readRecord = $storedDelegateCallRow?->delegationResults->subAgent;
        self::assertSame('label ' . self::MARKER_TEXT, $readRecord?->label);
        self::assertSame('verdict ' . self::MARKER_TEXT, $readRecord->runs->getRun(1)?->verdict);
        self::assertSame('go on ' . self::MARKER_TEXT, $readRecord->runs->getRun(2)?->openingMessage);
        $recordsOfConversation = $messagesService->findSubAgentRecordsOfConversation($this->buildConversation(self::PRIVATE_CONVERSATION_ID));
        self::assertSame('label ' . self::MARKER_TEXT, $recordsOfConversation->first()?->label);
    }

    public function testTheSignalTextsOfAPrivateConversationAreStoredEncodedAndItsMarksCompareTheStoredText(): void
    {
        $messagesService = $this->getMessagesService();
        $conversation = $this->buildConversation(self::PRIVATE_CONVERSATION_ID);
        $this->insertSignalRow(601, self::PRIVATE_CONVERSATION_ID, 3, (string)$this->contentCodec->encodeText(self::PRIVATE_CONVERSATION_ID, 'first click', 'AIConversationMessage.message'));

        self::assertSame('first click', $messagesService->findNewestSignalWaitingForRunningTurnOfSource($conversation, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK)?->message);
        self::assertTrue($messagesService->replaceTextOfSignalWaitingForRunningTurn(601, 'newer click ' . self::MARKER_TEXT));
        self::assertStringNotContainsString(self::MARKER_TEXT, (string)$this->findStoredRow(DBAIConversationMessageModel::getTableName(), 601)['message']);

        $staleSignal = $this->buildLoadedSignal(601, self::PRIVATE_CONVERSATION_ID, 'first click');
        self::assertFalse($messagesService->markSignalReadUnlessItsTextChanged($staleSignal), 'the text changed since it was loaded');
        $loadedSignal = $this->buildLoadedSignal(601, self::PRIVATE_CONVERSATION_ID, 'newer click ' . self::MARKER_TEXT);
        self::assertTrue($messagesService->markSignalReadUnlessItsTextChanged($loadedSignal), 'the stored text decodes to the loaded one');
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $this->findStoredRow(DBAIConversationMessageModel::getTableName(), 601)['status']);

        $this->insertSignalRow(602, self::PRIVATE_CONVERSATION_ID, 4, (string)$this->contentCodec->encodeText(self::PRIVATE_CONVERSATION_ID, 'a run end', 'AIConversationMessage.message'));
        $readSignals = $messagesService->findAndMarkReadSignalsWaitingForRunningTurn($conversation);
        self::assertSame(['a run end'], array_map(static fn (AIConversationMessage $readSignal): string => (string)$readSignal->message, $readSignals));
    }

    public function testAWaitingSignalOfAnOpenConversationIsMarkedAsBefore(): void
    {
        $messagesService = $this->getMessagesService();
        $this->insertSignalRow(701, self::OPEN_CONVERSATION_ID, 3, 'a click');

        self::assertTrue($messagesService->replaceTextOfSignalWaitingForRunningTurn(701, 'a newer click'));
        self::assertSame('a newer click', $this->findStoredRow(DBAIConversationMessageModel::getTableName(), 701)['message']);
        self::assertFalse($messagesService->markSignalReadUnlessItsTextChanged($this->buildLoadedSignal(701, self::OPEN_CONVERSATION_ID, 'a click')));
        self::assertTrue($messagesService->markSignalReadUnlessItsTextChanged($this->buildLoadedSignal(701, self::OPEN_CONVERSATION_ID, 'a newer click')));
    }

    public function testTheWidgetRowsOfAPrivateConversationAreNarrowedByTheMarkersOfTheirDecodedText(): void
    {
        $messageTextField = 'AIConversationMessage.message';
        foreach ([[901, 1, 'here is a ```widget block'], [902, 2, 'a plain answer']] as [$messageId, $indexInConversation, $assistantText]) {
            $this->insertRow(DBAIConversationMessageModel::getTableName(), [
                'id' => $messageId,
                'aiConversationId' => self::PRIVATE_CONVERSATION_ID,
                'indexInConversation' => $indexInConversation,
                'messageType' => AIConversationMessage::MESSAGE_TEXT,
                'role' => AIConversationMessage::ROLE_ASSISTANT,
                'message' => (string)$this->contentCodec->encodeText(self::PRIVATE_CONVERSATION_ID, $assistantText, $messageTextField),
            ]);
        }

        $widgetRows = $this->getMessagesService()->findWidgetAndReactionRows($this->buildConversation(self::PRIVATE_CONVERSATION_ID));

        self::assertSame([901], array_map(static fn (AIConversationMessage $widgetRow): int => (int)$widgetRow->id, $widgetRows?->getElements() ?? []));
    }

    public function testAMessageOfAPrivateConversationGetsNoEmbedding(): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => 801,
            'aiConversationId' => self::PRIVATE_CONVERSATION_ID,
            'indexInConversation' => 1,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => AIConversationMessage::ROLE_USER,
            'message' => 'an owner text',
        ]);
        $textMessage = new AIConversationMessage();
        $textMessage->id = 801;
        $textMessage->aiConversationId = self::PRIVATE_CONVERSATION_ID;
        $textMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $textMessage->role = AIConversationMessage::ROLE_USER;
        $textMessage->message = 'an owner text';

        self::assertFalse($this->getMessagesService()->embedMessage($textMessage));
    }

    protected function getMessagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }

    /** A conversation object that names a stored row and nothing else (a stand-in: its setting is not loaded). */
    protected function buildConversation(int $conversationId): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = $conversationId;
        return $conversation;
    }

    protected function buildExecutedCallMessage(int $messageId): AIConversationMessage
    {
        $executedToolCall = new ToolCall();
        $executedToolCall->toolCallId = 'call_1';
        $executedToolCall->name = 'readPage';
        $executedToolCall->arguments = [];
        $executedToolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $executedToolCall->executionLease = 'lease';
        $executedToolCall->result = 'the page says ' . self::MARKER_TEXT;
        $callMessage = new AIConversationMessage();
        $callMessage->id = $messageId;
        $callMessage->toolCall = $executedToolCall;
        return $callMessage;
    }

    protected function buildLoadedSignal(int $messageId, int $conversationId, string $loadedText): AIConversationMessage
    {
        $loadedSignal = new AIConversationMessage();
        $loadedSignal->id = $messageId;
        $loadedSignal->aiConversationId = $conversationId;
        $loadedSignal->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $loadedSignal->signalSource = AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK;
        $loadedSignal->status = AIConversationMessage::STATUS_PENDING;
        $loadedSignal->message = $loadedText;
        return $loadedSignal;
    }

    /** @param array<string, mixed> $storedToolCall */
    protected function insertToolCallRow(int $messageId, int $conversationId, int $indexInConversation, array $storedToolCall): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_TOOL_CALL,
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'message' => '',
            'toolCall' => json_encode($storedToolCall, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    protected function insertSignalRow(int $messageId, int $conversationId, int $indexInConversation, string $storedText): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_SIGNAL,
            'role' => AIConversationMessage::ROLE_SYSTEM,
            'message' => $storedText,
            'signalSource' => AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK,
            'status' => AIConversationMessage::STATUS_PENDING,
        ]);
    }

    /** @return array<string|int, mixed> */
    protected function findStoredJsonColumn(int $messageId, string $columnName): array
    {
        $storedMessage = $this->findStoredRow(DBAIConversationMessageModel::getTableName(), $messageId);
        self::assertNotNull($storedMessage);
        return json_decode((string)$storedMessage[$columnName], true, 512, JSON_THROW_ON_ERROR);
    }
}
