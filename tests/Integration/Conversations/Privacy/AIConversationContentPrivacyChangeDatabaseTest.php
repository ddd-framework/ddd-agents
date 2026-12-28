<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentPrivacyChangeResult;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Exceptions\Conversations\Privacy\AIConversationContentPrivacyChangeRefusedException;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionApprovalRequestModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCallModel;
use DDD\Domain\AI\Repo\DB\Conversations\Compaction\DBAIConversationCompactionNodeModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChangeModel;
use DDD\Domain\AI\Repo\DB\Conversations\Memories\DBAgentMemoryModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Repo\DB\Conversations\TraceEvents\DBAIConversationTraceEventModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls\DBAgentWriteToolCallModel;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoriesService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentPrivacyChangeService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use Throwable;

/**
 * Converting an EXISTING conversation open ↔ private ({@see AIConversationContentPrivacyChangeService}) on MariaDB and
 * PostgreSQL, with synthetic sample data: both directions give the texts back, a second call changes nothing, going
 * private deletes what a private conversation does not keep, the keys built from text follow the state, the memories
 * (with a dedup collision) and the delegated child are converted, a running, owed or queued turn refuses while an
 * ended one does not, outside a transaction it is refused, a rollback leaves every row as before, and both orders of
 * an application's own binding (bound first, unbound after) work.
 */
class AIConversationContentPrivacyChangeDatabaseTest extends DatabaseTestCase
{
    public const int ACCOUNT_ID = 951;

    public const int AGENT_SPACE_ID = 71;

    public const int ROOT_CONVERSATION_ID = 9101;

    public const int CHILD_CONVERSATION_ID = 9102;

    public const int OWNER_MESSAGE_ID = 91011;

    public const int TOOL_CALL_MESSAGE_ID = 91012;

    public const int STEP_WIDGET_MESSAGE_ID = 91013;

    public const int CHILD_MESSAGE_ID = 91021;

    public const int STEP_CONFIRMATION_ID = 9301;

    public const int TURN_EVENT_ID = 9401;

    public const int BACKGROUND_JOB_ID = 9501;

    public const int BACKGROUND_TOOL_CALL_ID = 9502;

    public const int APPROVAL_REQUEST_ID = 9601;

    public const int MEMORY_ID = 9701;

    public const int OTHER_MEMORY_ID = 9702;

    public const int COMPACTION_NODE_ID = 9801;

    public const string SECRET = 'SecretAlphaOfTheSample';

    public const string OWNER_TEXT = 'Please remember ' . self::SECRET . ' for me.';

    public const string CHILD_TEXT = 'The child read ' . self::SECRET . '.';

    public const string MEMORY_TEXT = 'The owner likes ' . self::SECRET . '.';

    protected HostBoundContentCodecService $contentCodec;

    protected function setUp(): void
    {
        parent::setUp();
        Config::overrideSettingForTest(AgentMemoriesService::CONFIG_MEMORY_STORE_ENABLED, true);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->contentCodec = new HostBoundContentCodecService();
        $this->replaceService(AIConversationContentCodecService::class, $this->contentCodec);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'privacy-change@example.test']);
        $this->insertAgentSpaceRow(['id' => self::AGENT_SPACE_ID, 'accountId' => self::ACCOUNT_ID]);
        $this->seedOpenConversationTree();
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        Config::resetSettingOverridesForTest();
    }

    public function testMadePrivateEveryTextIsEncodedAndMadeOpenAgainEveryTextReadsAsBefore(): void
    {
        $result = $this->changeContentPrivacyInATransaction(true);

        self::assertSame([self::ROOT_CONVERSATION_ID, self::CHILD_CONVERSATION_ID], $result->convertedConversationIds, 'the delegated child is converted with its root');
        self::assertTrue(AIConversationContentCodecService::isEncodedText($this->readColumn(DBAIConversationMessageModel::getTableName(), self::OWNER_MESSAGE_ID, 'message')));
        self::assertTrue(AIConversationContentCodecService::isEncodedText($this->readColumn(DBAIConversationMessageModel::getTableName(), self::CHILD_MESSAGE_ID, 'message')), 'the child message is encoded');
        self::assertStringNotContainsString(self::SECRET, $this->readColumn(DBAIConversationMessageModel::getTableName(), self::TOOL_CALL_MESSAGE_ID, 'toolCall'));
        self::assertStringNotContainsString(self::SECRET, $this->readColumn(DBAIConversationModel::getTableName(), self::ROOT_CONVERSATION_ID, 'episodicHistory'));
        self::assertStringNotContainsString(self::SECRET, $this->readColumn(DBAIConversationTurnEventModel::getTableName(), self::TURN_EVENT_ID, 'subject'));
        self::assertStringNotContainsString(self::SECRET, $this->readColumn(DBAgentStepConfirmationModel::getTableName(), self::STEP_CONFIRMATION_ID, 'toolArgumentsJson'));
        self::assertStringContainsString('"isContentPrivate":true', str_replace(' ', '', $this->readColumn(DBAIConversationModel::getTableName(), self::CHILD_CONVERSATION_ID, 'contextRetentionSettings')));
        self::assertContains(DBAIConversationMessageModel::getTableName(), $result->writtenTableNames);
        self::assertGreaterThan(0, $result->convertedValueCount);

        $this->changeContentPrivacyInATransaction(false);

        self::assertSame(self::OWNER_TEXT, $this->readColumn(DBAIConversationMessageModel::getTableName(), self::OWNER_MESSAGE_ID, 'message'));
        self::assertSame(self::CHILD_TEXT, $this->readColumn(DBAIConversationMessageModel::getTableName(), self::CHILD_MESSAGE_ID, 'message'));
        $toolCallDocument = json_decode($this->readColumn(DBAIConversationMessageModel::getTableName(), self::TOOL_CALL_MESSAGE_ID, 'toolCall'), true);
        self::assertSame(['q' => self::SECRET], $toolCallDocument['arguments']);
        self::assertSame('some_tool', $toolCallDocument['name']);
        self::assertSame('The history mentions ' . self::SECRET, $this->readColumn(DBAIConversationModel::getTableName(), self::ROOT_CONVERSATION_ID, 'episodicHistory'));
        self::assertSame(self::SECRET . ' subject', $this->readColumn(DBAIConversationTurnEventModel::getTableName(), self::TURN_EVENT_ID, 'subject'));
        self::assertStringNotContainsString('isContentPrivate', (string)$this->readColumn(DBAIConversationModel::getTableName(), self::ROOT_CONVERSATION_ID, 'contextRetentionSettings'));
    }

    public function testASecondCallInTheSameDirectionChangesNothing(): void
    {
        $this->changeContentPrivacyInATransaction(true);
        $rowsAfterTheFirstCall = $this->dumpConversationTables();

        $secondResult = $this->changeContentPrivacyInATransaction(true);

        self::assertSame(0, $secondResult->convertedValueCount);
        self::assertSame(0, $secondResult->recalculatedKeyCount);
        self::assertSame(0, $secondResult->deletedRowCount);
        self::assertSame($rowsAfterTheFirstCall, $this->dumpConversationTables(), 'every row as after the first call');

        $this->changeContentPrivacyInATransaction(false);
        $rowsAfterOpening = $this->dumpConversationTables();
        $secondOpenResult = $this->changeContentPrivacyInATransaction(false);
        self::assertSame(0, $secondOpenResult->convertedValueCount);
        self::assertSame(0, $secondOpenResult->recalculatedKeyCount);
        self::assertSame($rowsAfterOpening, $this->dumpConversationTables());
    }

    public function testGoingPrivateDeletesWhatAPrivateConversationDoesNotKeep(): void
    {
        $result = $this->changeContentPrivacyInATransaction(true);

        self::assertSame(0, $this->countRows(DBAIConversationTraceEventModel::getTableName()), 'no trace event');
        self::assertSame(0, $this->countRows(DBAIConversationMessageEmbeddingModel::getTableName()), 'no message embedding');
        self::assertContains(DBAIConversationTraceEventModel::getTableName(), $result->deletedFromTableNames);
        self::assertContains(DBAIConversationMessageEmbeddingModel::getTableName(), $result->deletedFromTableNames);
        $requestSnapshot = json_decode($this->readColumn(DBAIConversationMessageModel::getTableName(), self::TOOL_CALL_MESSAGE_ID, 'requestSnapshot'), true);
        self::assertArrayNotHasKey('sentPayloadJson', $requestSnapshot, 'no full request snapshot');
        self::assertArrayNotHasKey('modelCallRetriesJson', $requestSnapshot, 'no retry record');
        self::assertSame('test-model', $requestSnapshot['modelName']);
        self::assertArrayNotHasKey('recordChanges', json_decode($this->readColumn(DBAIConversationMessageModel::getTableName(), self::TOOL_CALL_MESSAGE_ID, 'toolCall'), true), 'no record-change capture');
        $writeToolCall = $this->findStoredRow(DBAgentWriteToolCallModel::getTableName(), 9901);
        self::assertNull($writeToolCall['argumentsSummary']);
        self::assertNull($writeToolCall['reason']);
        $fileChange = $this->findStoredRow(DBAIConversationFileChangeModel::getTableName(), 9902);
        self::assertNull($fileChange['diffPreview']);
        self::assertNull($fileChange['diffStorageKey']);
        self::assertSame(AIConversationFileChange::DIFF_STATE_UNAVAILABLE, $fileChange['diffState']);
        self::assertSame(['diffs/sample-diff'], $result->diffStorageKeysToErase, 'the stored diff is erased after the commit');
        self::assertSame(1, (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote(DBAIConversationCompactionNodeModel::getTableName())
            . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ' . self::COMPACTION_NODE_ID
        ));
        self::assertGreaterThanOrEqual(1, $result->clearedRowCount, 'the compaction node embedding, the write call and the file change are cleared');
    }

    public function testTheKeysBuiltFromTextFollowTheStateAndTheStepWidgetKeepsItsHash(): void
    {
        $plainContentHash = AgentStepConfirmation::computeContentHash('some_tool', ['q' => self::SECRET], null);
        $plainEventKey = $this->readColumn(DBAIConversationTurnEventModel::getTableName(), self::TURN_EVENT_ID, 'eventKey');

        $this->changeContentPrivacyInATransaction(true);

        $keyedContentHash = $this->readColumn(DBAgentStepConfirmationModel::getTableName(), self::STEP_CONFIRMATION_ID, 'contentHash');
        self::assertSame($this->contentCodec->calculateKeyedContentHashForContentPrivacyChange(self::ROOT_CONVERSATION_ID, $plainContentHash), $keyedContentHash);
        self::assertSame($this->contentCodec->calculateKeyedContentHashForContentPrivacyChange(self::ROOT_CONVERSATION_ID, 'record-7'), $this->readColumn(DBAgentStepConfirmationModel::getTableName(), self::STEP_CONFIRMATION_ID, 'targetKey'));
        $widgetMessage = $this->contentCodec->decodeJsonDocument(self::ROOT_CONVERSATION_ID, $this->readColumn(DBAIConversationMessageModel::getTableName(), self::STEP_WIDGET_MESSAGE_ID, 'toolCall'), AIConversationContentFields::MESSAGE_TOOL_CALL);
        self::assertStringContainsString($keyedContentHash, (string)$widgetMessage, 'the widget carries the hash the click sends back');
        self::assertStringNotContainsString($plainContentHash, (string)$widgetMessage);
        self::assertNotSame($plainEventKey, $this->readColumn(DBAIConversationTurnEventModel::getTableName(), self::TURN_EVENT_ID, 'eventKey'));
        self::assertStringNotContainsString(self::SECRET, $this->readColumn(DBAIConversationTurnEventModel::getTableName(), self::TURN_EVENT_ID, 'eventKey'));
        self::assertSame(
            substr($this->contentCodec->calculateKeyedContentHashForContentPrivacyChange(self::ROOT_CONVERSATION_ID, '{"q":"' . self::SECRET . '"}'), 0, 32),
            $this->readColumn(DBAgentBackgroundToolCallModel::getTableName(), self::BACKGROUND_TOOL_CALL_ID, 'argumentsHash')
        );
        self::assertNotSame(hash('sha256', 'mail|send|{}'), $this->readColumn(DBAgentConnectionApprovalRequestModel::getTableName(), self::APPROVAL_REQUEST_ID, 'contentHash'));

        $this->changeContentPrivacyInATransaction(false);

        self::assertSame($plainContentHash, $this->readColumn(DBAgentStepConfirmationModel::getTableName(), self::STEP_CONFIRMATION_ID, 'contentHash'));
        self::assertStringContainsString($plainContentHash, $this->readColumn(DBAIConversationMessageModel::getTableName(), self::STEP_WIDGET_MESSAGE_ID, 'toolCall'));
        self::assertSame($plainEventKey, $this->readColumn(DBAIConversationTurnEventModel::getTableName(), self::TURN_EVENT_ID, 'eventKey'));
        self::assertSame(md5('{"q":"' . self::SECRET . '"}'), $this->readColumn(DBAgentBackgroundToolCallModel::getTableName(), self::BACKGROUND_TOOL_CALL_ID, 'argumentsHash'));
    }

    public function testTheMemoriesFollowAndAKeyAnotherMemoryHoldsRetiresTheConvertedOne(): void
    {
        $result = $this->changeContentPrivacyInATransaction(true);

        $memoryRow = $this->findStoredRow(DBAgentMemoryModel::getTableName(), self::MEMORY_ID);
        self::assertTrue(AIConversationContentCodecService::isEncodedText($memoryRow['content']));
        self::assertTrue(AIConversationContentCodecService::isEncodedText($memoryRow['subject']));
        $keyedMemoryHash = $this->contentCodec->calculateMemoryContentKeyHash(self::AGENT_SPACE_ID, AgentMemory::normalizeContentForHash(self::MEMORY_TEXT));
        self::assertSame($keyedMemoryHash, $memoryRow['contentHash']);
        self::assertSame(1, $result->convertedMemoryCount);

        // an open memory of the space holds the md5 of the same text: opening the conversation again meets it
        $this->insertRow(DBAgentMemoryModel::getTableName(), [
            'id' => self::OTHER_MEMORY_ID,
            'accountId' => self::ACCOUNT_ID,
            'agentSpaceId' => self::AGENT_SPACE_ID,
            'scopeKey' => AgentMemory::SCOPE_KEY_PREFIX_AGENT_SPACE . self::AGENT_SPACE_ID,
            'content' => self::MEMORY_TEXT,
            'subject' => 'USER',
            'contentHash' => md5(AgentMemory::normalizeContentForHash(self::MEMORY_TEXT)),
        ]);
        $openResult = $this->changeContentPrivacyInATransaction(false);

        $retiredMemoryRow = $this->findStoredRow(DBAgentMemoryModel::getTableName(), self::MEMORY_ID);
        self::assertSame(self::MEMORY_TEXT, $retiredMemoryRow['content']);
        self::assertSame(md5(AgentMemory::normalizeContentForHash(self::MEMORY_TEXT)), $retiredMemoryRow['contentHash']);
        self::assertNotNull($retiredMemoryRow['invalidatedAt'], 'the converted memory is retired');
        self::assertSame(self::OTHER_MEMORY_ID, (int)$retiredMemoryRow['supersededByMemoryId'], 'the memory that held the key stays');
        self::assertNull($this->findStoredRow(DBAgentMemoryModel::getTableName(), self::OTHER_MEMORY_ID)['invalidatedAt']);
        self::assertSame(1, $openResult->retiredMemoryCount);
    }

    public function testMemoriesLeftToTheApplicationAreNotTouched(): void
    {
        $memoryRowBefore = $this->findStoredRow(DBAgentMemoryModel::getTableName(), self::MEMORY_ID);

        $result = $this->changeContentPrivacyInATransaction(true, false);

        self::assertTrue($result->memoriesLeftToTheApplication);
        self::assertSame($memoryRowBefore, $this->findStoredRow(DBAgentMemoryModel::getTableName(), self::MEMORY_ID));
    }

    /**
     * @return array<string, array{0: string, 1: string|null, 2: bool}>
     */
    public static function provideRunStates(): array
    {
        return [
            'running' => [AIConversationRunState::RUNNING, null, true],
            'queued' => [AIConversationRunState::QUEUED, null, true],
            'awaiting sub-agents' => [AIConversationRunState::AWAITING_DELEGATES, null, true],
            'idle with a turn owed' => [AIConversationRunState::IDLE, '2026-12-27 10:00:00', true],
            'failed' => [AIConversationRunState::FAILED, null, false],
            'failed with an old owed mark' => [AIConversationRunState::FAILED, '2026-12-27 10:00:00', false],
            'completed' => [AIConversationRunState::COMPLETED, null, false],
            'cancelled' => [AIConversationRunState::CANCELLED, null, false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideRunStates')]
    public function testOnlyARunningOwedOrQueuedTurnRefuses(string $runState, ?string $agentTurnOwedAt, bool $isRefused): void
    {
        foreach ([self::ROOT_CONVERSATION_ID, self::CHILD_CONVERSATION_ID] as $conversationId) {
            $isTheChecked = $conversationId === ($isRefused && $runState === AIConversationRunState::QUEUED ? self::CHILD_CONVERSATION_ID : self::ROOT_CONVERSATION_ID);
            $this->getDatabaseConnection()->executeStatement(
                'UPDATE ' . $this->getSqlDialect()->quote(DBAIConversationModel::getTableName())
                . ' SET ' . $this->getSqlDialect()->quote('runState') . ' = ?, ' . $this->getSqlDialect()->quote('agentTurnOwedAt') . ' = ?'
                . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
                [$isTheChecked ? $runState : AIConversationRunState::IDLE, $isTheChecked ? $agentTurnOwedAt : null, $conversationId]
            );
        }
        try {
            $this->changeContentPrivacyInATransaction(true);
            self::assertFalse($isRefused, 'a ' . $runState . ' conversation is refused');
        } catch (AIConversationContentPrivacyChangeRefusedException $refusal) {
            self::assertTrue($isRefused, 'a ' . $runState . ' conversation is at rest and converted');
            self::assertSame(AIConversationContentPrivacyChangeRefusedException::CODE_TURN_IN_PROGRESS, $refusal->refusalCode);
            self::assertSame(self::OWNER_TEXT, $this->readColumn(DBAIConversationMessageModel::getTableName(), self::OWNER_MESSAGE_ID, 'message'));
        }
    }

    public function testOutsideAnOpenTransactionTheChangeIsRefused(): void
    {
        try {
            $this->getPrivacyChangeService()->changeContentPrivacyOfConversation($this->loadConversation(self::ROOT_CONVERSATION_ID), true);
            self::fail('refused outside a transaction');
        } catch (AIConversationContentPrivacyChangeRefusedException $refusal) {
            self::assertSame(AIConversationContentPrivacyChangeRefusedException::CODE_NO_OPEN_TRANSACTION, $refusal->refusalCode);
            self::assertLessThanOrEqual(255, strlen($refusal->getMessage()));
        }
        self::assertSame(self::OWNER_TEXT, $this->readColumn(DBAIConversationMessageModel::getTableName(), self::OWNER_MESSAGE_ID, 'message'));
    }

    public function testADelegatedChildIsConvertedOnlyWithItsRoot(): void
    {
        $this->expectException(AIConversationContentPrivacyChangeRefusedException::class);
        $this->changeContentPrivacyInATransaction(true, true, self::CHILD_CONVERSATION_ID);
    }

    public function testARolledBackChangeLeavesEveryRowAsBefore(): void
    {
        $rowsBefore = $this->dumpConversationTables();
        $connection = $this->getDatabaseConnection();
        $connection->beginTransaction();
        $this->getPrivacyChangeService()->changeContentPrivacyOfConversation($this->loadConversation(self::ROOT_CONVERSATION_ID), true);
        $connection->rollBack();
        AIConversationContentCodecService::forgetContentPrivacyChangesOfThisProcess();

        self::assertSame($rowsBefore, $this->dumpConversationTables());
    }

    public function testWithoutTheKeyTheChangeIsRefusedAsLocked(): void
    {
        $this->contentCodec->lockedConversationIds = [self::CHILD_CONVERSATION_ID];
        $this->expectException(AIConversationContentLockedException::class);
        $this->changeContentPrivacyInATransaction(true);
    }

    public function testTheApplicationBindsFirstThenMakesTheConversationPrivate(): void
    {
        // the application's binding answers private before the call; the stored values are still open
        $this->contentCodec->boundAsPrivate = true;

        $this->changeContentPrivacyInATransaction(true);

        $storedOwnerText = $this->readColumn(DBAIConversationMessageModel::getTableName(), self::OWNER_MESSAGE_ID, 'message');
        self::assertTrue(AIConversationContentCodecService::isEncodedText($storedOwnerText));
        self::assertSame(self::OWNER_TEXT, $this->contentCodec->decodeText(self::ROOT_CONVERSATION_ID, $storedOwnerText, AIConversationContentFields::MESSAGE_TEXT), 'encoded once, not twice');
    }

    public function testTheApplicationMakesTheConversationOpenThenUnbinds(): void
    {
        $this->changeContentPrivacyInATransaction(true);
        // the application's binding still answers private during the call (it needs the key to decode)
        $this->contentCodec->boundAsPrivate = true;

        $this->changeContentPrivacyInATransaction(false);

        self::assertSame(self::OWNER_TEXT, $this->readColumn(DBAIConversationMessageModel::getTableName(), self::OWNER_MESSAGE_ID, 'message'), 'plain, never encoded again');
        self::assertSame(self::MEMORY_TEXT, $this->findStoredRow(DBAgentMemoryModel::getTableName(), self::MEMORY_ID)['content']);
        self::assertSame(
            AgentStepConfirmation::computeContentHash('some_tool', ['q' => self::SECRET], null),
            $this->readColumn(DBAgentStepConfirmationModel::getTableName(), self::STEP_CONFIRMATION_ID, 'contentHash')
        );
    }

    public function testWhileTheChangeRunsTheEntityMappingWritesTheTargetForm(): void
    {
        $this->contentCodec->boundAsPrivate = true;
        $contentPrivacyTargetBefore = AIConversationContentCodecService::enterContentPrivacyChangeOfConversation(self::ROOT_CONVERSATION_ID, false);
        try {
            $ownerMessage = AIConversationMessage::newInstance();
            $ownerMessage->id = self::OWNER_MESSAGE_ID;
            $ownerMessage->aiConversationId = self::ROOT_CONVERSATION_ID;
            $ownerMessage->message = 'written while the change runs';
            $ownerMessage->updatePartialIgnoringRights('message');
        } finally {
            AIConversationContentCodecService::restoreContentPrivacyChangeOfConversation(self::ROOT_CONVERSATION_ID, $contentPrivacyTargetBefore);
        }

        self::assertSame('written while the change runs', $this->readColumn(DBAIConversationMessageModel::getTableName(), self::OWNER_MESSAGE_ID, 'message'));
        self::assertNull(AIConversationContentCodecService::findContentPrivacyTargetOfChangeInProgress(self::ROOT_CONVERSATION_ID));
    }

    // -----------------------------------------------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------------------------------------------

    protected function changeContentPrivacyInATransaction(bool $makeContentPrivate, bool $areMemoriesConverted = true, int $conversationId = self::ROOT_CONVERSATION_ID): AIConversationContentPrivacyChangeResult
    {
        $connection = $this->getDatabaseConnection();
        $connection->beginTransaction();
        try {
            $result = $this->getPrivacyChangeService()->changeContentPrivacyOfConversation($this->loadConversation($conversationId), $makeContentPrivate, $areMemoriesConverted);
            $connection->commit();
        } catch (Throwable $throwable) {
            $connection->rollBack();
            throw $throwable;
        }
        // the next call reads the stored setting, as a new request would
        AIConversationContentCodecService::forgetContentPrivacyChangesOfThisProcess();
        return $result;
    }

    protected function getPrivacyChangeService(): AIConversationContentPrivacyChangeService
    {
        /** @var AIConversationContentPrivacyChangeService $aiConversationContentPrivacyChangeService */
        $aiConversationContentPrivacyChangeService = DDDService::instance()->getService(AIConversationContentPrivacyChangeService::class);
        return $aiConversationContentPrivacyChangeService;
    }

    protected function loadConversation(int $conversationId): AIConversation
    {
        $conversation = AIConversation::getService()->find($conversationId, useEntityRegistrCache: false);
        self::assertInstanceOf(AIConversation::class, $conversation);
        return $conversation;
    }

    protected function readColumn(string $tableName, int $rowId, string $columnName): ?string
    {
        $storedValue = $this->findStoredRow($tableName, $rowId)[$columnName] ?? null;
        return $storedValue === null ? null : (string)$storedValue;
    }

    protected function countRows(string $tableName): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne('SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote($tableName));
    }

    /**
     * Every row of the tables the conversion touches, by table and id (JSON documents normalised, the change times
     * left out).
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    protected function dumpConversationTables(): array
    {
        $dump = [];
        foreach ([
            DBAIConversationModel::getTableName(), DBAIConversationMessageModel::getTableName(), DBAIConversationTurnEventModel::getTableName(),
            DBAIConversationTraceEventModel::getTableName(), DBAgentStepConfirmationModel::getTableName(), DBAgentBackgroundToolCallModel::getTableName(),
            DBAgentMemoryModel::getTableName(), DBAgentWriteToolCallModel::getTableName(), DBAIConversationFileChangeModel::getTableName(),
            DBAgentConnectionApprovalRequestModel::getTableName(), DBAIConversationMessageEmbeddingModel::getTableName(),
        ] as $tableName) {
            foreach ($this->getDatabaseConnection()->fetchAllAssociative('SELECT * FROM ' . $this->getSqlDialect()->quote($tableName) . ' ORDER BY ' . $this->getSqlDialect()->quote('id')) as $storedRow) {
                unset($storedRow['updated']);
                foreach ($storedRow as $columnName => $storedValue) {
                    if (is_string($storedValue) && ($storedValue[0] ?? '') === '{') {
                        $decodedValue = json_decode($storedValue, true);
                        $storedRow[$columnName] = is_array($decodedValue) ? $decodedValue : $storedValue;
                    }
                }
                $dump[$tableName][(int)$storedRow['id']] = $storedRow;
            }
        }
        return $dump;
    }

    /** The open root with a delegated child and a row in every table the conversion touches, all synthetic */
    protected function seedOpenConversationTree(): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::ROOT_CONVERSATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'agentSpaceId' => self::AGENT_SPACE_ID,
            'runState' => AIConversationRunState::IDLE,
            'episodicHistory' => 'The history mentions ' . self::SECRET,
        ]);
        $this->insertMessage(self::OWNER_MESSAGE_ID, self::ROOT_CONVERSATION_ID, 1, AIConversationMessage::MESSAGE_TEXT, self::OWNER_TEXT, null, null);
        $this->insertMessage(self::TOOL_CALL_MESSAGE_ID, self::ROOT_CONVERSATION_ID, 2, AIConversationMessage::MESSAGE_TOOL_CALL, '', (string)json_encode([
            'name' => 'some_tool',
            'toolCallId' => 'call_1',
            'arguments' => ['q' => self::SECRET],
            'result' => 'found ' . self::SECRET,
            'status' => 'COMPLETED',
            'recordChanges' => ['note' => self::SECRET],
        ]), (string)json_encode([
            'modelName' => 'test-model',
            'sentPayloadJson' => '{"input":"' . self::SECRET . '"}',
            'rawResponseJson' => '{"output":"' . self::SECRET . '"}',
            'modelCallRetriesJson' => '[]',
        ]));
        $plainContentHash = AgentStepConfirmation::computeContentHash('some_tool', ['q' => self::SECRET], null);
        $this->insertMessage(self::STEP_WIDGET_MESSAGE_ID, self::ROOT_CONVERSATION_ID, 3, AIConversationMessage::MESSAGE_TOOL_CALL, '', (string)json_encode([
            'name' => 'ask_owner',
            'toolCallId' => 'call_2',
            'arguments' => [],
            'result' => 'step widget {"stepConfirmationId":' . self::STEP_CONFIRMATION_ID . ',"contentHash":"' . $plainContentHash . '"}',
            'status' => 'COMPLETED',
        ]), null);
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::CHILD_CONVERSATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'agentSpaceId' => self::AGENT_SPACE_ID,
            'runState' => AIConversationRunState::COMPLETED,
            'rootConversationId' => self::ROOT_CONVERSATION_ID,
            'delegatedFromMessageId' => self::TOOL_CALL_MESSAGE_ID,
        ]);
        $this->insertMessage(self::CHILD_MESSAGE_ID, self::CHILD_CONVERSATION_ID, 1, AIConversationMessage::MESSAGE_TEXT, self::CHILD_TEXT, null, null);
        $this->insertRow(DBAgentStepConfirmationModel::getTableName(), [
            'id' => self::STEP_CONFIRMATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'aiConversationId' => self::ROOT_CONVERSATION_ID,
            'toolName' => 'some_tool',
            'toolArgumentsJson' => '{"q":"' . self::SECRET . '"}',
            'contentHash' => $plainContentHash,
            'targetKey' => 'record-7',
            'linesHash' => hash('sha256', 'record-7' . "\n" . 'line' . "\n" . 'consequence'),
            'targetLine' => 'Change ' . self::SECRET,
            'status' => AgentStepConfirmation::STATUS_OPEN,
        ]);
        $this->insertRow(DBAIConversationTurnEventModel::getTableName(), [
            'id' => self::TURN_EVENT_ID,
            'aiConversationId' => self::ROOT_CONVERSATION_ID,
            'initiatorMessageIndex' => 1,
            'kind' => AIConversationTurnEvent::KIND_DECISION,
            'site' => 'sample',
            'subject' => self::SECRET . ' subject',
            'eventKey' => AIConversationTurnEvent::buildEventKey(self::ROOT_CONVERSATION_ID, 1, null, AIConversationTurnEvent::KIND_DECISION, 'sample', self::SECRET . ' subject'),
        ]);
        $this->insertRow(DBAIConversationTraceEventModel::getTableName(), [
            'aiConversationId' => self::ROOT_CONVERSATION_ID,
            'occurredAtUnixMs' => 1766800000000,
            'source' => 'sample',
            'eventType' => 'sample',
            'eventKey' => 'sample-trace-event',
            'summary' => 'trace of ' . self::SECRET,
        ]);
        $this->insertRow(DBAIConversationMessageEmbeddingModel::getTableName(), ['aiConversationMessageId' => self::OWNER_MESSAGE_ID]);
        $this->insertRow(DBAIConversationCompactionNodeModel::getTableName(), [
            'id' => self::COMPACTION_NODE_ID,
            'aiConversationId' => self::ROOT_CONVERSATION_ID,
            'level' => 1,
            'coveredFromMessageIndex' => 1,
            'coveredToMessageIndex' => 2,
            'summaryText' => 'summary of ' . self::SECRET,
            'fromRawMessages' => $this->getSqlDialect()->name() === 'postgres' ? 'true' : 1,
        ]);
        EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAIConversationCompactionNodeModel::class . ' compactionNode SET compactionNode.summaryEmbedding = VEC_FROM_TEXT(:oneVector) WHERE compactionNode.id = :id'
        )->setParameters(['oneVector' => '[' . implode(',', array_fill(0, 1536, '1')) . ']', 'id' => self::COMPACTION_NODE_ID])->execute();
        $this->insertRow(DBAgentBackgroundJobModel::getTableName(), [
            'id' => self::BACKGROUND_JOB_ID,
            'rootConversationId' => self::ROOT_CONVERSATION_ID,
            'startedByConversationId' => self::ROOT_CONVERSATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'kind' => 'tool.call',
            'reference' => 'sample',
            'label' => 'job of ' . self::SECRET,
            'state' => 'DONE',
            'delivery' => 'REPORT',
            'startedAt' => '2026-12-27 09:00:00',
            'deadlineAt' => '2026-12-27 10:00:00',
            'endedAt' => '2026-12-27 09:30:00',
            'reportedAt' => '2026-12-27 09:31:00',
        ]);
        $this->insertRow(DBAgentBackgroundToolCallModel::getTableName(), [
            'id' => self::BACKGROUND_TOOL_CALL_ID,
            'agentBackgroundJobId' => self::BACKGROUND_JOB_ID,
            'rootConversationId' => self::ROOT_CONVERSATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'toolCallMessageId' => self::TOOL_CALL_MESSAGE_ID,
            'toolName' => 'some_tool',
            'argumentsHash' => md5('{"q":"' . self::SECRET . '"}'),
            'gatePass' => '{}',
            'deliveryMode' => 'ATTACHED',
            'outcomeToolCall' => '{"result":"outcome ' . self::SECRET . '"}',
        ]);
        $this->insertRow(DBAgentConnectionApprovalRequestModel::getTableName(), [
            'id' => self::APPROVAL_REQUEST_ID,
            'accountId' => self::ACCOUNT_ID,
            'aiConversationId' => self::ROOT_CONVERSATION_ID,
            'capability' => 'mail',
            'operation' => 'send',
            'summary' => 'send ' . self::SECRET,
            'stepArgumentsJson' => '{}',
            'contentHash' => hash('sha256', 'mail|send|{}'),
            'options' => '{}',
        ]);
        $this->insertRow(DBAgentWriteToolCallModel::getTableName(), [
            'id' => 9901,
            'accountId' => self::ACCOUNT_ID,
            'conversationId' => self::ROOT_CONVERSATION_ID,
            'toolName' => 'write_tool',
            'effect' => 'WRITE',
            'outcome' => 'OK',
            'argumentsSummary' => 'wrote ' . self::SECRET,
            'reason' => 'because ' . self::SECRET,
        ]);
        $this->insertRow(DBAIConversationFileChangeModel::getTableName(), [
            'id' => 9902,
            'aiConversationId' => self::ROOT_CONVERSATION_ID,
            'source' => 'drive',
            'path' => 'notes/' . self::SECRET . '.md',
            'changeType' => 'MODIFIED',
            'diffState' => AIConversationFileChange::DIFF_STATE_STORED,
            'diffPreview' => '+ ' . self::SECRET,
            'diffStorageKey' => 'diffs/sample-diff',
        ]);
        $this->insertRow(DBAgentMemoryModel::getTableName(), [
            'id' => self::MEMORY_ID,
            'accountId' => self::ACCOUNT_ID,
            'agentSpaceId' => null,
            'scopeKey' => AgentMemory::SCOPE_KEY_PREFIX_ACCOUNT . self::ACCOUNT_ID,
            'content' => self::MEMORY_TEXT,
            'subject' => 'USER',
            'contentHash' => md5(AgentMemory::normalizeContentForHash(self::MEMORY_TEXT)),
            'sourceMessageId' => self::OWNER_MESSAGE_ID,
        ]);
    }

    protected function insertMessage(int $messageId, int $conversationId, int $indexInConversation, string $messageType, string $messageText, ?string $toolCallJson, ?string $requestSnapshotJson): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'messageType' => $messageType,
            'role' => $messageType === AIConversationMessage::MESSAGE_TEXT ? AIConversationMessage::ROLE_USER : 'assistant',
            'message' => $messageText,
            'toolCall' => $toolCallJson,
            'requestSnapshot' => $requestSnapshotJson,
        ]);
    }
}
