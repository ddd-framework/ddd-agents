<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Privacy;

use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCallModel;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Entities\Conversations\TraceEvents\AIConversationTraceEvent;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Entities\Conversations\WriteToolCalls\AgentWriteToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChangeModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Repo\DB\Conversations\TraceEvents\DBAIConversationTraceEventModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls\DBAgentWriteToolCallModel;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Services\Conversations\TraceEvents\AIConversationTraceEventsService;
use DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService;
use DDD\Domain\AI\Services\Conversations\WriteToolCalls\AgentWriteToolCallsService;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;
use ReflectionMethod;

/**
 * On both engines: the recorders and raw writers of the conversation services store no plain text of a private
 * conversation (the stored row holds no marker text) and leave an open conversation byte-identical.
 */
class PrivateConversationRecordsDatabaseTest extends DatabaseTestCase
{
    protected const int PRIVATE_CONVERSATION_ID = 310;

    protected const int OPEN_CONVERSATION_ID = 311;

    protected const int ACCOUNT_ID = 31;

    protected const string MARKER_TEXT = 'Secret plan of Ms Example';

    protected ReversibleAIConversationContentCodecService $codec;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->codec = new ReversibleAIConversationContentCodecService();
        $this->replaceService(AIConversationContentCodecService::class, $this->codec);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'owner@example.test']);
        $environment = AIConversationsService::currentEnvironment();
        foreach ([self::PRIVATE_CONVERSATION_ID => true, self::OPEN_CONVERSATION_ID => false] as $conversationId => $isContentPrivate) {
            $this->insertRow(DBAIConversationModel::getTableName(), [
                'id' => $conversationId,
                'accountId' => self::ACCOUNT_ID,
                'runState' => AIConversationRunState::IDLE,
                'contextRetentionSettings' => $isContentPrivate ? json_encode(['isContentPrivate' => true]) : null,
                'agentWorkingState' => json_encode(['environment' => $environment]),
                'summary' => json_encode(['title' => 'Title ' . $conversationId, 'text' => 'Summary ' . $conversationId]),
                'lastInboundMessageAt' => '2026-12-27 10:00:0' . ($conversationId - 310),
            ]);
        }
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testAWorkingStateSliceOfAPrivateConversationIsStoredEncodedWithReadableKeys(): void
    {
        $aIConversationsService = $this->getConversationsService();
        foreach ([self::PRIVATE_CONVERSATION_ID, self::OPEN_CONVERSATION_ID] as $conversationId) {
            $aIConversationsService->persistDayContextTextSlice($this->buildStandInConversation($conversationId), self::MARKER_TEXT);
        }

        $privateWorkingStateJson = $this->readColumn(DBAIConversationModel::getTableName(), 'agentWorkingState', self::PRIVATE_CONVERSATION_ID);
        $privateWorkingState = json_decode($privateWorkingStateJson, true);
        self::assertStringNotContainsString('Secret plan', $privateWorkingStateJson);
        self::assertArrayHasKey('dayContextText', $privateWorkingState, 'the key stays readable');
        self::assertSame(AIConversationsService::currentEnvironment(), $privateWorkingState['environment'], 'the environment stamp stays plain');
        self::assertSame(self::MARKER_TEXT, $this->codec->decodeText(self::PRIVATE_CONVERSATION_ID, $privateWorkingState['dayContextText'], AIConversationContentFields::CONVERSATION_AGENT_WORKING_STATE));

        $openWorkingState = json_decode($this->readColumn(DBAIConversationModel::getTableName(), 'agentWorkingState', self::OPEN_CONVERSATION_ID), true);
        self::assertSame(self::MARKER_TEXT, $openWorkingState['dayContextText'], 'an open conversation is unchanged');
    }

    public function testTheEpisodicHistoryTakesNoSummaryOfAPrivateConversation(): void
    {
        $recentConversations = $this->getConversationsService()->findRecentConversationsWithSummariesOfAccountIdAcrossAgentSpaces(self::ACCOUNT_ID);
        $conversationIds = array_map(static fn (AIConversation $aiConversation): int => (int)$aiConversation->id, $recentConversations?->getElements() ?? []);
        self::assertSame([self::OPEN_CONVERSATION_ID], $conversationIds);
    }

    public function testATreeCostTitleStoredEncodedIsReadDecoded(): void
    {
        $encodedTitle = $this->codec->encodeText(self::PRIVATE_CONVERSATION_ID, self::MARKER_TEXT, AIConversationContentFields::CONVERSATION_SUMMARY);
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $this->getSqlDialect()->quote(DBAIConversationModel::getTableName()) . ' SET ' . $this->getSqlDialect()->quote('summary') . ' = ? WHERE '
            . $this->getSqlDialect()->quote('id') . ' = ?',
            [json_encode(['title' => $encodedTitle]), self::PRIVATE_CONVERSATION_ID]
        );
        $aIConversationCostRows = $this->getConversationsService()->findConversationTreeCostRows(self::PRIVATE_CONVERSATION_ID);
        self::assertSame(self::MARKER_TEXT, $aIConversationCostRows->first()?->title);

        $this->codec->lockedConversationIds = [self::PRIVATE_CONVERSATION_ID];
        self::assertNull($this->getConversationsService()->findConversationTreeCostRows(self::PRIVATE_CONVERSATION_ID)->first()?->title, 'locked: no title, no failure');
    }

    public function testATurnEventOfAPrivateConversationKeepsItsStatesAndEncodesItsTexts(): void
    {
        /** @var AIConversationTurnEventsService $aIConversationTurnEventsService */
        $aIConversationTurnEventsService = DDDService::instance()->getService(AIConversationTurnEventsService::class);
        foreach ([self::PRIVATE_CONVERSATION_ID, self::OPEN_CONVERSATION_ID] as $conversationId) {
            $aIConversationTurnEvent = AIConversationTurnEvent::newInstance();
            $aIConversationTurnEvent->aiConversationId = $conversationId;
            $aIConversationTurnEvent->initiatorMessageIndex = 1;
            $aIConversationTurnEvent->kind = AIConversationTurnEvent::KIND_TURN_END;
            $aIConversationTurnEvent->site = 'turn';
            $aIConversationTurnEvent->setPayloadArray(['outcome' => AIConversationTurnEvent::OUTCOME_FAILED, 'note' => self::MARKER_TEXT, 'steps' => 3]);
            self::assertTrue($aIConversationTurnEventsService->recordEvent($aIConversationTurnEvent));
        }

        $privatePayloadJson = $this->readTurnEventPayload(self::PRIVATE_CONVERSATION_ID);
        $privatePayload = json_decode($privatePayloadJson, true);
        self::assertStringNotContainsString('Secret plan', $privatePayloadJson);
        self::assertSame(AIConversationTurnEvent::OUTCOME_FAILED, $privatePayload['outcome'], 'the outcome the run claims read stays plain');
        self::assertSame(3, $privatePayload['steps']);
        self::assertSame(['outcome' => AIConversationTurnEvent::OUTCOME_FAILED, 'note' => self::MARKER_TEXT, 'steps' => 3], json_decode((string)$this->codec->decodeJsonDocument(self::PRIVATE_CONVERSATION_ID, $privatePayloadJson, AIConversationContentFields::TURN_EVENT_PAYLOAD), true));
        self::assertSame(['outcome' => AIConversationTurnEvent::OUTCOME_FAILED, 'note' => self::MARKER_TEXT, 'steps' => 3], json_decode($this->readTurnEventPayload(self::OPEN_CONVERSATION_ID), true));
    }

    public function testATraceOfAPrivateConversationIsNotRecordedAndItsCallEventsAreDeletedOnTheLink(): void
    {
        /** @var AIConversationTraceEventsService $aIConversationTraceEventsService */
        $aIConversationTraceEventsService = DDDService::instance()->getService(AIConversationTraceEventsService::class);
        self::assertSame(2, $aIConversationTraceEventsService->recordEvents([
            $this->buildTraceEvent('private-1', self::PRIVATE_CONVERSATION_ID, 70),
            $this->buildTraceEvent('open-1', self::OPEN_CONVERSATION_ID, 71),
            $this->buildTraceEvent('setup-of-private', null, 72),
        ]));
        $aIConversationTraceEventsService->attachCallEventsToConversation(72, self::PRIVATE_CONVERSATION_ID);

        $storedEventKeys = $this->getDatabaseConnection()->fetchFirstColumn(
            'SELECT ' . $this->getSqlDialect()->quote('eventKey') . ' FROM ' . $this->getSqlDialect()->quote(DBAIConversationTraceEventModel::getTableName())
            . ' ORDER BY ' . $this->getSqlDialect()->quote('id')
        );
        self::assertSame(['open-1'], $storedEventKeys);
    }

    public function testTheWriteCallJournalOfAPrivateConversationKeepsNoTexts(): void
    {
        /** @var AgentWriteToolCallsService $agentWriteToolCallsService */
        $agentWriteToolCallsService = DDDService::instance()->getService(AgentWriteToolCallsService::class);
        foreach ([self::PRIVATE_CONVERSATION_ID, self::OPEN_CONVERSATION_ID] as $conversationId) {
            $agentWriteToolCallsService->recordFinishedCall(AgentWriteToolCall::forFinishedCall(
                self::ACCOUNT_ID, 'renameFolder', MCPToolEffect::WRITE, ['name' => self::MARKER_TEXT, 'reason' => self::MARKER_TEXT],
                AgentWriteToolCall::OUTCOME_APPLIED, $conversationId, 12, null
            ));
        }
        $journalRows = $this->getDatabaseConnection()->fetchAllAssociative(
            'SELECT * FROM ' . $this->getSqlDialect()->quote(DBAgentWriteToolCallModel::getTableName()) . ' ORDER BY ' . $this->getSqlDialect()->quote('conversationId')
        );
        self::assertCount(2, $journalRows);
        self::assertNull($journalRows[0]['argumentsSummary']);
        self::assertNull($journalRows[0]['reason']);
        self::assertSame('renameFolder', $journalRows[0]['toolName']);
        self::assertStringContainsString('Secret plan', (string)$journalRows[1]['argumentsSummary'], 'an open conversation is unchanged');
    }

    public function testAJobOfAPrivateConversationStoresItsLabelNoteAndOutcomeEncoded(): void
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        $jobIdsByConversationId = [];
        foreach ([self::PRIVATE_CONVERSATION_ID, self::OPEN_CONVERSATION_ID] as $conversationId) {
            $agentBackgroundJob = $this->insertRunningJobThroughTheService($agentBackgroundJobsService, $conversationId);
            self::assertSame(self::MARKER_TEXT, $agentBackgroundJob->label, 'the loaded job keeps the text');
            self::assertTrue($agentBackgroundJobsService->recordProgressOfRunningJob($agentBackgroundJob, self::MARKER_TEXT . ' (note)'));
            $jobIdsByConversationId[$conversationId] = (int)$agentBackgroundJob->id;
        }

        $privateJobRow = $this->findStoredRow(DBAgentBackgroundJobModel::getTableName(), $jobIdsByConversationId[self::PRIVATE_CONVERSATION_ID]);
        self::assertStringNotContainsString('Secret plan', (string)$privateJobRow['label']);
        self::assertStringNotContainsString('Secret plan', (string)$privateJobRow['liveNote']);
        self::assertSame(self::MARKER_TEXT . ' (note)', $this->codec->decodeText(self::PRIVATE_CONVERSATION_ID, (string)$privateJobRow['liveNote'], AIConversationContentFields::BACKGROUND_JOB_LIVE_NOTE));
        self::assertSame(AgentBackgroundJob::LIVE_STATUS_RUNNING, $privateJobRow['liveStatus']);

        $openJobRow = $this->findStoredRow(DBAgentBackgroundJobModel::getTableName(), $jobIdsByConversationId[self::OPEN_CONVERSATION_ID]);
        self::assertSame(self::MARKER_TEXT, $openJobRow['label']);
        self::assertSame(self::MARKER_TEXT . ' (note)', $openJobRow['liveNote']);
    }

    public function testAnInterruptedStepOfAPrivateConversationGetsNoOutcomeText(): void
    {
        foreach ([1 => self::PRIVATE_CONVERSATION_ID, 2 => self::OPEN_CONVERSATION_ID] as $stepId => $conversationId) {
            $this->insertRow(DBAgentStepConfirmationModel::getTableName(), [
                'id' => $stepId,
                'accountId' => self::ACCOUNT_ID,
                'aiConversationId' => $conversationId,
                'toolName' => 'createDriveFolder',
                'toolCallId' => 'call-' . $stepId,
                'toolPackageClass' => 'App\\Presentation\\Mcp\\Drive\\DriveMCPPackage',
                'toolArgumentsJson' => '{}',
                'contentHash' => 'hash-' . $stepId,
                'targetLine' => 'create folder ' . $stepId,
                'status' => AgentStepConfirmation::STATUS_RUNNING,
                'answeredAt' => '2026-01-01 00:00:00',
            ]);
        }
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
        self::assertSame(2, $agentStepConfirmationsService->failInterruptedRuns());

        $privateStepRow = $this->findStoredRow(DBAgentStepConfirmationModel::getTableName(), 1);
        $openStepRow = $this->findStoredRow(DBAgentStepConfirmationModel::getTableName(), 2);
        self::assertSame(AgentStepConfirmation::STATUS_FAILED, $privateStepRow['status']);
        self::assertNull($privateStepRow['resultExcerpt']);
        self::assertSame(AgentStepConfirmation::STATUS_FAILED, $openStepRow['status']);
        self::assertNotEmpty($openStepRow['resultExcerpt'], 'an open conversation is unchanged');
    }

    public function testAFileChangeOfAPrivateConversationStoresItsPathEncodedAndNoDiff(): void
    {
        /** @var AIConversationFileChangesService $aIConversationFileChangesService */
        $aIConversationFileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        $fileChanges = [];
        foreach ([self::PRIVATE_CONVERSATION_ID, self::OPEN_CONVERSATION_ID] as $conversationId) {
            $aIConversationFileChange = AIConversationFileChange::newInstance();
            $aIConversationFileChange->aiConversationId = $conversationId;
            $aIConversationFileChange->rootConversationId = $conversationId;
            $aIConversationFileChange->accountId = self::ACCOUNT_ID;
            $aIConversationFileChange->source = AIConversationFileChange::SOURCE_SANDBOX;
            $aIConversationFileChange->path = 'notes/' . self::MARKER_TEXT . '.md';
            $aIConversationFileChange->changeType = 'MODIFIED';
            $aIConversationFileChange->diffState = AIConversationFileChange::DIFF_STATE_NONE;
            $aIConversationFileChange->sha256After = str_repeat('a', 64);
            $fileChanges[] = $aIConversationFileChange;
        }
        (new ReflectionMethod($aIConversationFileChangesService, 'insertFileChanges'))->invoke($aIConversationFileChangesService, $fileChanges);

        $storedRows = $this->getDatabaseConnection()->fetchAllAssociative(
            'SELECT * FROM ' . $this->getSqlDialect()->quote(DBAIConversationFileChangeModel::getTableName()) . ' ORDER BY ' . $this->getSqlDialect()->quote('aiConversationId')
        );
        self::assertStringNotContainsString('Secret plan', (string)$storedRows[0]['path']);
        self::assertSame('notes/' . self::MARKER_TEXT . '.md', $storedRows[1]['path'], 'an open conversation is unchanged');
        self::assertSame('notes/' . self::MARKER_TEXT . '.md', $fileChanges[0]->path, 'the row in memory keeps the text');

        // the drive completion finds the private row by its decoded path
        self::assertSame(2, $aIConversationFileChangesService->completeDriveVersionsOfCommittedFile(
            [self::PRIVATE_CONVERSATION_ID, self::OPEN_CONVERSATION_ID], 'notes/' . self::MARKER_TEXT . '.md', str_repeat('a', 64), 5, 6, null
        ));
    }

    protected function insertRunningJobThroughTheService(AgentBackgroundJobsService $agentBackgroundJobsService, int $conversationId): AgentBackgroundJob
    {
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->rootConversationId = $conversationId;
        $agentBackgroundJob->startedByConversationId = $conversationId;
        $agentBackgroundJob->toolCallMessageId = null;
        $agentBackgroundJob->accountId = self::ACCOUNT_ID;
        $agentBackgroundJob->kind = 'test';
        $agentBackgroundJob->reference = 'ref-' . $conversationId;
        $agentBackgroundJob->label = self::MARKER_TEXT;
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_RUNNING;
        $agentBackgroundJob->delivery = AgentBackgroundJob::DELIVERY_RESUME;
        $agentBackgroundJob->startedAt = new DateTime();
        $agentBackgroundJob->deadlineAt = (new DateTime())->modify('+10 minutes');
        $agentBackgroundJob->nextCheckAt = null;
        $agentBackgroundJob->checkCount = 0;
        $agentBackgroundJob->endedAt = null;
        $agentBackgroundJob->reportedAt = null;
        $agentBackgroundJob->reportKind = null;
        $agentBackgroundJob->outcome = null;
        (new ReflectionMethod($agentBackgroundJobsService, 'insertJobRow'))->invoke($agentBackgroundJobsService, $agentBackgroundJob);
        return $agentBackgroundJob;
    }

    protected function buildTraceEvent(string $eventKey, ?int $conversationId, int $agentVoiceCallId): AIConversationTraceEvent
    {
        $traceEvent = new AIConversationTraceEvent();
        $traceEvent->aiConversationId = $conversationId;
        $traceEvent->agentVoiceCallId = $agentVoiceCallId;
        $traceEvent->occurredAtUnixMs = 1762000000123;
        $traceEvent->source = AIConversationTraceEvent::SOURCE_VOICE_WORKER;
        $traceEvent->eventType = AIConversationTraceEvent::EVENT_TYPE_TRANSCRIPT_SENTENCE_PERSISTED;
        $traceEvent->eventKey = $eventKey;
        $traceEvent->summary = self::MARKER_TEXT;
        $traceEvent->payload = json_encode(['text' => self::MARKER_TEXT]);
        return $traceEvent;
    }

    /** A conversation without its settings loaded: the codec reads the row */
    public function testAStepWrittenThroughTheEntityMappingStoresNoPlainTextAndReadsBack(): void
    {
        $storedStepIds = [];
        foreach ([self::PRIVATE_CONVERSATION_ID, self::OPEN_CONVERSATION_ID] as $conversationId) {
            $agentStepConfirmation = AgentStepConfirmation::newInstance();
            $agentStepConfirmation->accountId = self::ACCOUNT_ID;
            $agentStepConfirmation->aiConversationId = $conversationId;
            $agentStepConfirmation->toolName = 'renameWorld';
            $agentStepConfirmation->toolPackageClass = 'Test\\Package';
            $agentStepConfirmation->toolArgumentsJson = json_encode(['name' => self::MARKER_TEXT]);
            $agentStepConfirmation->contentHash = AgentStepConfirmation::computeContentHash('renameWorld', ['name' => self::MARKER_TEXT], $conversationId);
            $agentStepConfirmation->targetLine = 'Rename to ' . self::MARKER_TEXT;
            $agentStepConfirmation->consequenceLine = 'The world is called ' . self::MARKER_TEXT;
            $agentStepConfirmation->targetKey = AgentStepConfirmation::keyHashForPrivateConversation($conversationId, 'world:' . self::MARKER_TEXT);
            $agentStepConfirmation->status = AgentStepConfirmation::STATUS_OPEN;
            $storedStepConfirmation = $agentStepConfirmation->update();
            $storedStepIds[$conversationId] = (int)$storedStepConfirmation->id;
        }

        $privateRow = $this->getDatabaseConnection()->fetchAssociative(
            'SELECT * FROM ' . $this->getSqlDialect()->quote(DBAgentStepConfirmationModel::getTableName()) . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
            [$storedStepIds[self::PRIVATE_CONVERSATION_ID]]
        );
        $openRow = $this->getDatabaseConnection()->fetchAssociative(
            'SELECT * FROM ' . $this->getSqlDialect()->quote(DBAgentStepConfirmationModel::getTableName()) . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
            [$storedStepIds[self::OPEN_CONVERSATION_ID]]
        );
        self::assertStringNotContainsString('Secret plan', (string)json_encode($privateRow), 'no column of the private step holds the text, keys and hashes included');
        self::assertSame('renameWorld', $privateRow['toolName']);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $privateRow['status']);
        self::assertStringContainsString('Secret plan', (string)$openRow['targetLine'], 'an open step is stored as before');
        self::assertSame('world:' . self::MARKER_TEXT, $openRow['targetKey']);

        $loadedStepConfirmation = AgentStepConfirmation::getService()->find($storedStepIds[self::PRIVATE_CONVERSATION_ID], false);
        self::assertSame('Rename to ' . self::MARKER_TEXT, $loadedStepConfirmation->targetLine);
        self::assertSame(['name' => self::MARKER_TEXT], json_decode((string)$loadedStepConfirmation->toolArgumentsJson, true));
    }

    public function testAClickOnAStepOfALockedPrivateConversationRunsNothing(): void
    {
        $this->codec->lockedConversationIds = [self::PRIVATE_CONVERSATION_ID];
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);

        $this->expectException(\DDD\Infrastructure\Exceptions\ConflictException::class);
        $agentStepConfirmationsService->execute(self::PRIVATE_CONVERSATION_ID, 1, 'any', self::ACCOUNT_ID);
    }

    public function testAJobOfAPrivateConversationStartsWithALabelOfTheFullLength(): void
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        $fullLengthLabel = str_pad(self::MARKER_TEXT, 255, '.');
        $privateConversation = AIConversation::getService()->find(self::PRIVATE_CONVERSATION_ID, false);

        $agentBackgroundJob = $agentBackgroundJobsService->startJobOfConversation(
            $privateConversation,
            \DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobStart::create('test', 'ref-full-label', $fullLengthLabel, (new DateTime())->modify('+10 minutes'))
        );

        $storedLabel = $this->readColumn(DBAgentBackgroundJobModel::getTableName(), 'label', (int)$agentBackgroundJob->id);
        self::assertStringNotContainsString('Secret plan', $storedLabel, 'the label is stored encoded');
        self::assertSame($fullLengthLabel, $agentBackgroundJob->label, 'the started job keeps its text');
        self::assertSame($fullLengthLabel, AgentBackgroundJob::getService()->find((int)$agentBackgroundJob->id, false)->label, 'and reads it back');
    }

    public function testTheGatePassOfABackgroundCallOfAPrivateConversationIsStoredEncodedAndItsHashIsKeyed(): void
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        /** @var AgentToolCallBackgroundJobsService $agentToolCallBackgroundJobsService */
        $agentToolCallBackgroundJobsService = DDDService::instance()->getService(AgentToolCallBackgroundJobsService::class);
        $agentBackgroundJob = $this->insertRunningJobThroughTheService($agentBackgroundJobsService, self::PRIVATE_CONVERSATION_ID);
        $toolCall = new ToolCall();
        $toolCall->name = 'readDocuments';
        $toolCall->arguments = ['query' => self::MARKER_TEXT];

        $agentBackgroundToolCall = AgentBackgroundToolCall::newInstance();
        $agentBackgroundToolCall->agentBackgroundJobId = (int)$agentBackgroundJob->id;
        $agentBackgroundToolCall->rootConversationId = self::PRIVATE_CONVERSATION_ID;
        $agentBackgroundToolCall->accountId = self::ACCOUNT_ID;
        $agentBackgroundToolCall->toolCallMessageId = 1;
        $agentBackgroundToolCall->toolName = 'readDocuments';
        $agentBackgroundToolCall->argumentsHash = $agentToolCallBackgroundJobsService->buildArgumentsHash($toolCall, self::PRIVATE_CONVERSATION_ID);
        $agentBackgroundToolCall->gatePass = MCPToolGatePass::create('Example\\ToolPackage', ['query' => self::MARKER_TEXT], null, null, null, null);
        $agentBackgroundToolCall->deliveryMode = AgentBackgroundToolCall::DELIVERY_ATTACHED;
        $agentBackgroundToolCall = $agentBackgroundToolCall->update();

        $storedGatePassJson = $this->readColumn(DBAgentBackgroundToolCallModel::getTableName(), 'gatePass', (int)$agentBackgroundToolCall->id);
        self::assertStringNotContainsString('Secret plan', $storedGatePassJson, 'the gated arguments are stored encoded');
        self::assertSame('Example\\ToolPackage', json_decode($storedGatePassJson, true)['toolPackageClass'], 'the package stays plain for the release');
        $readToolCall = $agentToolCallBackgroundJobsService->findToolCallOfJobWithoutCache((int)$agentBackgroundJob->id);
        self::assertSame(['query' => self::MARKER_TEXT], $readToolCall->gatePass->gatedArguments, 'the pass reads back');

        $storedArgumentsHash = $this->readColumn(DBAgentBackgroundToolCallModel::getTableName(), 'argumentsHash', (int)$agentBackgroundToolCall->id);
        self::assertNotSame(md5($toolCall->argumentsAsJson()), $storedArgumentsHash, 'the hash of a private call is keyed');
        self::assertSame(32, strlen($storedArgumentsHash));
        self::assertSame(md5($toolCall->argumentsAsJson()), $agentToolCallBackgroundJobsService->buildArgumentsHash($toolCall, self::OPEN_CONVERSATION_ID), 'an open conversation keeps the md5');
        self::assertSame(
            (int)$agentBackgroundJob->id,
            $agentToolCallBackgroundJobsService->findUnreportedJobIdOfTheSameCall(self::PRIVATE_CONVERSATION_ID, 'readDocuments', $agentToolCallBackgroundJobsService->buildArgumentsHash($toolCall, self::PRIVATE_CONVERSATION_ID)),
            'the same call is still found'
        );

        $this->codec->lockedConversationIds = [self::PRIVATE_CONVERSATION_ID];
        $lockedToolCall = $agentToolCallBackgroundJobsService->findToolCallOfJobWithoutCache((int)$agentBackgroundJob->id);
        self::assertNull($lockedToolCall->gatePass ?? null, 'a locked read carries no pass');
        $releasableGatePass = (new ReflectionMethod($agentToolCallBackgroundJobsService, 'findGatePassOfCallForRelease'))->invoke($agentToolCallBackgroundJobsService, $lockedToolCall);
        self::assertInstanceOf(MCPToolGatePass::class, $releasableGatePass, 'the release still gets the pass');
        self::assertSame('Example\\ToolPackage', $releasableGatePass->toolPackageClass);
        self::assertSame([], $releasableGatePass->gatedArguments, 'without any text');
    }

    public function testTheSubjectOfATurnEventOfAPrivateConversationIsStoredEncodedAndKeysNoText(): void
    {
        /** @var AIConversationTurnEventsService $aIConversationTurnEventsService */
        $aIConversationTurnEventsService = DDDService::instance()->getService(AIConversationTurnEventsService::class);
        foreach ([self::PRIVATE_CONVERSATION_ID, self::OPEN_CONVERSATION_ID] as $conversationId) {
            $aIConversationTurnEvent = AIConversationTurnEvent::newInstance();
            $aIConversationTurnEvent->aiConversationId = $conversationId;
            $aIConversationTurnEvent->initiatorMessageIndex = 2;
            $aIConversationTurnEvent->kind = AIConversationTurnEvent::KIND_TURN_END;
            $aIConversationTurnEvent->site = 'consent';
            $aIConversationTurnEvent->subject = 'sendMail ' . self::MARKER_TEXT;
            self::assertTrue($aIConversationTurnEventsService->recordEvent($aIConversationTurnEvent));
        }
        $storedRows = $this->getDatabaseConnection()->fetchAllAssociative(
            'SELECT ' . $this->getSqlDialect()->quote('aiConversationId') . ', ' . $this->getSqlDialect()->quote('subject') . ', ' . $this->getSqlDialect()->quote('eventKey')
            . ' FROM ' . $this->getSqlDialect()->quote(DBAIConversationTurnEventModel::getTableName()) . ' WHERE ' . $this->getSqlDialect()->quote('site') . " = 'consent'"
        );
        $storedRowsByConversation = array_column($storedRows, null, 'aiConversationId');
        $privateRow = $storedRowsByConversation[self::PRIVATE_CONVERSATION_ID];
        self::assertStringNotContainsString('Secret plan', $privateRow['subject'] . $privateRow['eventKey']);
        self::assertSame('sendMail ' . self::MARKER_TEXT, $this->codec->decodeText(self::PRIVATE_CONVERSATION_ID, $privateRow['subject'], AIConversationContentFields::TURN_EVENT_SUBJECT));
        self::assertSame('sendMail ' . self::MARKER_TEXT, $storedRowsByConversation[self::OPEN_CONVERSATION_ID]['subject'], 'an open conversation is unchanged');
        self::assertStringContainsString('Secret plan', $storedRowsByConversation[self::OPEN_CONVERSATION_ID]['eventKey']);

        // the payload update of the same event (a new event object, as a decision builds it) finds the row by the same key
        $updatedTurnEvent = AIConversationTurnEvent::newInstance();
        $updatedTurnEvent->aiConversationId = self::PRIVATE_CONVERSATION_ID;
        $updatedTurnEvent->initiatorMessageIndex = 2;
        $updatedTurnEvent->evaluationMessageIndex = null;
        $updatedTurnEvent->kind = AIConversationTurnEvent::KIND_TURN_END;
        $updatedTurnEvent->site = 'consent';
        $updatedTurnEvent->subject = 'sendMail ' . self::MARKER_TEXT;
        $updatedTurnEvent->eventKey = AIConversationTurnEvent::buildEventKey(self::PRIVATE_CONVERSATION_ID, 2, null, AIConversationTurnEvent::KIND_TURN_END, 'consent', 'sendMail ' . self::MARKER_TEXT);
        $updatedTurnEvent->setPayloadArray(['outcome' => AIConversationTurnEvent::OUTCOME_FAILED, 'steps' => 7]);
        $aIConversationTurnEventsService->updateEventPayload($updatedTurnEvent);
        $updatedPayloadJson = (string)$this->getDatabaseConnection()->fetchOne(
            'SELECT ' . $this->getSqlDialect()->quote('payload') . ' FROM ' . $this->getSqlDialect()->quote(DBAIConversationTurnEventModel::getTableName())
            . ' WHERE ' . $this->getSqlDialect()->quote('eventKey') . ' = ?',
            [$privateRow['eventKey']]
        );
        self::assertSame(7, json_decode($updatedPayloadJson, true)['steps'] ?? null, 'the update reached the row');
    }

    protected function buildStandInConversation(int $conversationId): AIConversation
    {
        $aiConversation = AIConversation::newInstance();
        $aiConversation->id = $conversationId;
        return $aiConversation;
    }

    protected function getConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        return $aIConversationsService;
    }

    protected function readColumn(string $tableName, string $columnName, int $id): string
    {
        return (string)$this->getDatabaseConnection()->fetchOne(
            'SELECT ' . $this->getSqlDialect()->quote($columnName) . ' FROM ' . $this->getSqlDialect()->quote($tableName) . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
            [$id]
        );
    }

    protected function readTurnEventPayload(int $conversationId): string
    {
        return (string)$this->getDatabaseConnection()->fetchOne(
            'SELECT ' . $this->getSqlDialect()->quote('payload') . ' FROM ' . $this->getSqlDialect()->quote(DBAIConversationTurnEventModel::getTableName())
            . ' WHERE ' . $this->getSqlDialect()->quote('aiConversationId') . ' = ?',
            [$conversationId]
        );
    }
}
