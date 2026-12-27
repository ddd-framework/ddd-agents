<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\MessageHandlers\AgentMemoryCurateHandler;
use DDD\Domain\AI\MessageHandlers\AgentMemoryCurateMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Memories\DBAgentMemoryModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoriesService;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoryCurationModelCallsService;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoryCurationService;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoryStoreService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Services\Texts\Embeddings\AITextEmbeddingsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Agents\AgentMemoryMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentMemoryRememberRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentMemorySearchRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentMemoryUpdateRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Memories\AgentMemoryCurationModelCallsServiceDouble;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;
use DDD\Tests\Agents\Voice\Domain\AI\Services\Voice\Ring\RecordingLoggerDouble;

/**
 * Memories of private conversations ({@see AIConversation::isContentPrivate()}) on MariaDB and PostgreSQL:
 *
 * - the curation of a private conversation keeps every memory (also one about the owner) in the conversation's space,
 *   stores content and subject encoded with the keyed hash of the space, never calls the embedding provider, finds
 *   the same fact of a second private conversation of the space as a duplicate and traces counts only; while the
 *   conversation is locked nothing is written and its messages stay for a later harvest;
 * - recall: a later private conversation of the space reads the directive, an open one never does, a locked source or
 *   reader gives no line; `searchMemory` and `remember` in a private conversation make no embedding call; an open
 *   conversation cannot edit a memory of a private one.
 */
class PrivateConversationMemoriesDatabaseTest extends DatabaseTestCase
{
    public const int ACCOUNT_ID = 851;

    public const int AGENT_SPACE_ID = 61;

    public const int FIRST_PRIVATE_CONVERSATION_ID = 8601;

    public const int SECOND_PRIVATE_CONVERSATION_ID = 8602;

    public const int OPEN_CONVERSATION_ID = 8603;

    public const string PRIVATE_SETTINGS_JSON = '{"isContentPrivate":true}';

    public const string OWNER_FACT = 'the owner drinks green tea every morning';

    /** @var string The scripted answer of the extraction and the reconciliation: one fact about the owner as a person */
    public const string ONE_OWNER_FACT_ANSWER = '{"operations":[{"operation":"ADD","type":"FACT","subject":"USER","content":"' . self::OWNER_FACT . '"}]}';

    protected ReversibleAIConversationContentCodecService $contentCodec;

    protected RecordingTextEmbeddingsService $recordingTextEmbeddingsService;

    protected AgentMemoryCurationModelCallsServiceDouble $modelCallsServiceDouble;

    protected TraceRecordingAgentMemoryCurationService $traceRecordingCurationService;

    protected function setUp(): void
    {
        parent::setUp();
        Config::overrideSettingForTest(AgentMemoriesService::CONFIG_MEMORY_STORE_ENABLED, true);
        $this->contentCodec = new ReversibleAIConversationContentCodecService();
        $this->replaceService(AIConversationContentCodecService::class, $this->contentCodec);
        $this->recordingTextEmbeddingsService = new RecordingTextEmbeddingsService();
        $this->replaceService(AITextEmbeddingsService::class, $this->recordingTextEmbeddingsService);
        $this->modelCallsServiceDouble = new AgentMemoryCurationModelCallsServiceDouble();
        $this->replaceService(AgentMemoryCurationModelCallsService::class, $this->modelCallsServiceDouble);
        $this->traceRecordingCurationService = new TraceRecordingAgentMemoryCurationService();
        $this->replaceService(AgentMemoryCurationService::class, $this->traceRecordingCurationService);

        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'private-memories@example.test']);
        $this->insertAgentSpaceRow(['id' => self::AGENT_SPACE_ID, 'accountId' => self::ACCOUNT_ID]);
        $account = Account::newInstance();
        $account->id = self::ACCOUNT_ID;
        AuthService::instance()->setAccount($account);
        $this->insertConversation(self::FIRST_PRIVATE_CONVERSATION_ID, self::PRIVATE_SETTINGS_JSON);
        $this->insertConversation(self::SECOND_PRIVATE_CONVERSATION_ID, self::PRIVATE_SETTINGS_JSON);
        $this->insertConversation(self::OPEN_CONVERSATION_ID, null);
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
    }

    public function testTheCurationOfAPrivateConversationStoresAnEncodedMemoryOfItsSpaceWithoutAnEmbedding(): void
    {
        $ownerMessageId = $this->insertOwnerMessage(self::FIRST_PRIVATE_CONVERSATION_ID, 1, 'I drink green tea every morning.');
        $this->modelCallsServiceDouble->scriptedAnswers = [self::ONE_OWNER_FACT_ANSWER, self::ONE_OWNER_FACT_ANSWER];

        $agentMemoryReconcileResult = $this->traceRecordingCurationService->curateConversation($this->loadConversation(self::FIRST_PRIVATE_CONVERSATION_ID));

        self::assertSame(1, $agentMemoryReconcileResult->applied->count());
        $storedRow = $this->findStoredRow(DBAgentMemoryModel::getTableName(), (int)$agentMemoryReconcileResult->applied->first()->id);
        self::assertSame(self::AGENT_SPACE_ID, (int)$storedRow['agentSpaceId'], 'a memory about the owner stays in the space of the private conversation');
        self::assertTrue(AIConversationContentCodecService::isEncodedText($storedRow['content']), 'content encoded');
        self::assertTrue(AIConversationContentCodecService::isEncodedText($storedRow['subject']), 'subject encoded');
        self::assertSame(32, strlen((string)$storedRow['contentHash']));
        self::assertNotSame(md5(AgentMemory::normalizeContentForHash(self::OWNER_FACT)), $storedRow['contentHash'], 'a keyed hash, no md5 of the text');
        self::assertSame([], $this->recordingTextEmbeddingsService->embeddedTexts, 'no text reaches an embedding provider');
        self::assertNotNull($this->findStoredRow(DBAIConversationMessageModel::getTableName(), $ownerMessageId)['memoryIngestedAt']);

        $readMemory = $this->getAgentMemoryStoreService()->find((int)$storedRow['id'], false);
        self::assertSame(self::OWNER_FACT, $readMemory?->content, 'read decoded');
        self::assertSame(AgentMemory::SUBJECT_USER, $readMemory?->subject);
    }

    public function testTheSameFactOfASecondPrivateConversationOfTheSpaceIsADuplicateAndTheTraceHasCountsOnly(): void
    {
        $this->insertOwnerMessage(self::FIRST_PRIVATE_CONVERSATION_ID, 1, 'I drink green tea every morning.');
        $this->insertOwnerMessage(self::SECOND_PRIVATE_CONVERSATION_ID, 1, 'As said, green tea every morning.');
        $this->modelCallsServiceDouble->scriptedAnswers = array_fill(0, 4, self::ONE_OWNER_FACT_ANSWER);

        $this->traceRecordingCurationService->curateConversation($this->loadConversation(self::FIRST_PRIVATE_CONVERSATION_ID));
        $secondResult = $this->traceRecordingCurationService->curateConversation($this->loadConversation(self::SECOND_PRIVATE_CONVERSATION_ID));

        self::assertSame(0, $secondResult->applied->count(), 'the same fact is no second memory');
        self::assertSame(1, $this->countMemoryRows());
        self::assertSame(1, $secondResult->orderedNeighbours->count(), 'the private memory of the space is the neighbour');
        self::assertSame('{"candidates":1}', $this->traceRecordingCurationService->findContextOfEvent('memory.curate.extracted'));
        self::assertSame('{"operations":1}', $this->traceRecordingCurationService->findContextOfEvent('memory.curate.reconciled'));
        foreach ($this->traceRecordingCurationService->traceLines as $traceLine) {
            self::assertStringNotContainsString('green tea', $traceLine);
        }
        self::assertSame([], $this->recordingTextEmbeddingsService->embeddedTexts);
    }

    public function testAStoredDuplicateIsReturnedBeforeTheInsertAndLeavesASurroundingTransactionUsable(): void
    {
        $storedMemory = $this->storePrivateMemory(self::FIRST_PRIVATE_CONVERSATION_ID, AgentMemory::MEMORY_TYPE_FACT, 'the owner drinks green tea');
        $databaseConnection = $this->getDatabaseConnection();
        $databaseConnection->beginTransaction();
        try {
            // persisted directly, with no duplicate lookup first (a host whose own lookup missed the row)
            $secondMemory = $this->storePrivateMemory(self::SECOND_PRIVATE_CONVERSATION_ID, AgentMemory::MEMORY_TYPE_FACT, 'The owner drinks  green tea');
            self::assertSame((int)$storedMemory->id, (int)$secondMemory->id, 'the stored memory is the answer, no second row');
            self::assertFalse($databaseConnection->isRollbackOnly(), 'no key violation inside the transaction');
            self::assertSame(1, $this->countMemoryRows());
        } finally {
            $databaseConnection->rollBack();
        }
    }

    public function testALockedPrivateConversationIsNotCuratedAndItsMessagesStayForALaterHarvest(): void
    {
        $ownerMessageId = $this->insertOwnerMessage(self::FIRST_PRIVATE_CONVERSATION_ID, 1, 'I drink green tea every morning.');
        $this->modelCallsServiceDouble->scriptedAnswers = [self::ONE_OWNER_FACT_ANSWER, self::ONE_OWNER_FACT_ANSWER];
        $this->contentCodec->lockedConversationIds = [self::FIRST_PRIVATE_CONVERSATION_ID];
        $recordingLogger = new RecordingLoggerDouble();

        (new AgentMemoryCurateHandler(null, $recordingLogger))(new AgentMemoryCurateMessage(self::FIRST_PRIVATE_CONVERSATION_ID));

        self::assertSame(0, $this->countMemoryRows());
        self::assertSame([], $this->modelCallsServiceDouble->loadedStages, 'no model call');
        self::assertNull($this->findStoredRow(DBAIConversationMessageModel::getTableName(), $ownerMessageId)['memoryIngestedAt']);
        self::assertNotSame([], $recordingLogger->findMessagesContaining('private and locked'));
        foreach ($recordingLogger->records as $record) {
            self::assertNotSame('error', $record['level'], 'a locked conversation is never a failure');
        }

        $this->contentCodec->lockedConversationIds = [];
        (new AgentMemoryCurateHandler(null, $recordingLogger))(new AgentMemoryCurateMessage(self::FIRST_PRIVATE_CONVERSATION_ID));
        self::assertSame(1, $this->countMemoryRows(), 'unlocked, the next harvest stores it');
    }

    public function testALaterPrivateConversationOfTheSpaceReadsTheDirectiveAndAnOpenOneDoesNot(): void
    {
        $this->storePrivateMemory(self::FIRST_PRIVATE_CONVERSATION_ID, AgentMemory::MEMORY_TYPE_DIRECTIVE, 'always answer in rhymes');
        $this->storeOpenMemory(AgentMemory::MEMORY_TYPE_DIRECTIVE, 'sign every mail with the shop name');

        self::assertSame(
            ['always answer in rhymes', 'sign every mail with the shop name'],
            $this->collectSortedContents($this->getAgentMemoryStoreService()->findCurrentDirectivesReadByConversation(
                $this->loadConversation(self::SECOND_PRIVATE_CONVERSATION_ID),
                self::ACCOUNT_ID,
                self::AGENT_SPACE_ID
            )->getElements())
        );
        $privateDirectivesBlock = (string)$this->loadConversation(self::SECOND_PRIVATE_CONVERSATION_ID)->findMemoryDirectivesBlock();
        self::assertStringContainsString('always answer in rhymes', $privateDirectivesBlock);
        $openDirectivesBlock = (string)$this->loadConversation(self::OPEN_CONVERSATION_ID)->findMemoryDirectivesBlock();
        self::assertStringContainsString('sign every mail with the shop name', $openDirectivesBlock);
        self::assertStringNotContainsString('rhymes', $openDirectivesBlock, 'an open conversation never reads a memory of a private one');

        $this->contentCodec->lockedConversationIds = [self::FIRST_PRIVATE_CONVERSATION_ID];
        self::assertStringNotContainsString('rhymes', (string)$this->loadConversation(self::SECOND_PRIVATE_CONVERSATION_ID)->findMemoryDirectivesBlock(), 'its source is locked: no line');
        $this->contentCodec->lockedConversationIds = [self::SECOND_PRIVATE_CONVERSATION_ID];
        self::assertStringNotContainsString('rhymes', (string)$this->loadConversation(self::SECOND_PRIVATE_CONVERSATION_ID)->findMemoryDirectivesBlock(), 'the reader is locked: no line');
    }

    public function testSearchMemoryInAPrivateConversationNeverEmbedsTheQuery(): void
    {
        $this->storePrivateMemory(self::FIRST_PRIVATE_CONVERSATION_ID, AgentMemory::MEMORY_TYPE_FACT, 'the owner drinks green tea every morning');
        $this->storeOpenMemory(AgentMemory::MEMORY_TYPE_FACT, 'the shop sells green tea in bulk');
        $this->storeOpenMemory(AgentMemory::MEMORY_TYPE_FACT, 'the van is parked behind the shop');
        $this->recordingTextEmbeddingsService->embeddedTexts = [];
        $agentMemorySearchRequestDto = new AgentMemorySearchRequestDto();
        $agentMemorySearchRequestDto->query = 'green tea';

        $privateSearchResult = $this->getAgentMemoryMCPPackage()->searchMemory(
            $agentMemorySearchRequestDto,
            $this->getAgentMemoryStoreService(),
            $this->buildCallProvenance(self::SECOND_PRIVATE_CONVERSATION_ID)
        )->toLlmMarkdown();

        self::assertSame([], $this->recordingTextEmbeddingsService->embeddedTexts, 'the query of a private conversation is never embedded');
        self::assertStringContainsString('the owner drinks green tea every morning', $privateSearchResult);
        self::assertStringContainsString('the shop sells green tea in bulk', $privateSearchResult);
        self::assertStringNotContainsString('van', $privateSearchResult, 'no shared word: no hit');

        $openSearchResult = $this->getAgentMemoryMCPPackage()->searchMemory(
            $agentMemorySearchRequestDto,
            $this->getAgentMemoryStoreService(),
            $this->buildCallProvenance(self::OPEN_CONVERSATION_ID)
        )->toLlmMarkdown();
        self::assertSame(['green tea'], $this->recordingTextEmbeddingsService->embeddedTexts, 'an open conversation searches by embedding as before');
        self::assertStringNotContainsString('the owner drinks', $openSearchResult);
    }

    public function testRememberInAPrivateConversationStoresAnEncodedMemoryOfItsSpaceWithoutAnEmbedding(): void
    {
        $agentMemoryRememberRequestDto = new AgentMemoryRememberRequestDto();
        $agentMemoryRememberRequestDto->content = 'the owner is allergic to nuts';
        $agentMemoryRememberRequestDto->subject = AgentMemory::SUBJECT_USER;
        $ownerMessageId = $this->insertOwnerMessage(self::SECOND_PRIVATE_CONVERSATION_ID, 1, 'Remember: I am allergic to nuts.');

        $rememberedMemory = $this->getAgentMemoryMCPPackage()->remember(
            $agentMemoryRememberRequestDto,
            $this->getAgentMemoryStoreService(),
            $this->buildCallProvenance(self::SECOND_PRIVATE_CONVERSATION_ID, $ownerMessageId)
        )->toLlmMarkdown();

        self::assertStringContainsString('the owner is allergic to nuts', $rememberedMemory);
        self::assertSame([], $this->recordingTextEmbeddingsService->embeddedTexts);
        $storedRow = $this->getDatabaseConnection()->fetchAssociative('SELECT * FROM ' . $this->getSqlDialect()->quote(DBAgentMemoryModel::getTableName()));
        self::assertSame(self::AGENT_SPACE_ID, (int)$storedRow['agentSpaceId']);
        self::assertTrue(AIConversationContentCodecService::isEncodedText($storedRow['content']));
        self::assertSame(32, strlen((string)$storedRow['contentHash']));

        $agentMemoryUpdateRequestDto = new AgentMemoryUpdateRequestDto();
        $agentMemoryUpdateRequestDto->memoryId = (int)$storedRow['id'];
        $agentMemoryUpdateRequestDto->content = 'the owner likes nuts';
        $this->expectException(NotFoundException::class);
        $this->getAgentMemoryMCPPackage()->updateMemory($agentMemoryUpdateRequestDto, $this->getAgentMemoryStoreService(), $this->buildCallProvenance(self::OPEN_CONVERSATION_ID));
    }

    protected function insertConversation(int $conversationId, ?string $contextRetentionSettingsJson): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => $conversationId,
            'created' => '2026-03-02 09:00:00',
            'accountId' => self::ACCOUNT_ID,
            'agentSpaceId' => self::AGENT_SPACE_ID,
            'contextRetentionSettings' => $contextRetentionSettingsJson,
        ]);
    }

    /** An owner text message of the conversation, stored as the package stores it (encoded for a private one) */
    protected function insertOwnerMessage(int $conversationId, int $indexInConversation, string $text): int
    {
        $messageId = $conversationId * 10 + $indexInConversation;
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'created' => '2026-03-02 09:00:0' . $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => AIConversationMessage::ROLE_USER,
            'message' => $this->contentCodec->encodeText($conversationId, $text, AIConversationContentFields::MESSAGE_TEXT),
        ]);
        return $messageId;
    }

    protected function storePrivateMemory(int $conversationId, string $memoryType, string $content): AgentMemory
    {
        $agentMemory = AgentMemory::buildStated($content, $memoryType, null);
        $agentMemory->sourceMessageId = $this->insertOwnerMessage($conversationId, 5, $content);
        $agentMemory->anchorToScope(self::ACCOUNT_ID, self::AGENT_SPACE_ID);
        return $this->getAgentMemoryStoreService()->persistMemoryFromConversation($agentMemory, $this->loadConversation($conversationId));
    }

    protected function storeOpenMemory(string $memoryType, string $content): AgentMemory
    {
        $agentMemory = AgentMemory::buildStated($content, $memoryType, null);
        $agentMemory->anchorToScope(self::ACCOUNT_ID, self::AGENT_SPACE_ID);
        return $this->getAgentMemoryStoreService()->persistMemory($agentMemory);
    }

    protected function buildCallProvenance(int $conversationId, ?int $sourceUserMessageId = null): AgentToolCallProvenance
    {
        $sourceUserMessage = null;
        if ($sourceUserMessageId !== null) {
            $sourceUserMessage = AIConversationMessage::newInstance();
            $sourceUserMessage->id = $sourceUserMessageId;
        }
        $conversation = $this->loadConversation($conversationId);
        // the space of the conversation, as the loop hands it to a tool call
        return new AgentToolCallProvenance(
            sourceUserMessage: $sourceUserMessage,
            conversationId: $conversationId,
            agentSpace: $conversation->agentSpace ?? null,
            conversation: $conversation
        );
    }

    protected function loadConversation(int $conversationId): AIConversation
    {
        $conversation = AIConversation::getService()->find($conversationId, useEntityRegistrCache: false);
        self::assertInstanceOf(AIConversation::class, $conversation);
        return $conversation;
    }

    protected function countMemoryRows(): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne('SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote(DBAgentMemoryModel::getTableName()));
    }

    /**
     * @param AgentMemory[] $agentMemories
     * @return string[]
     */
    protected function collectSortedContents(array $agentMemories): array
    {
        $contents = [];
        foreach ($agentMemories as $agentMemory) {
            $contents[] = $agentMemory->content;
        }
        sort($contents);
        return $contents;
    }

    protected function getAgentMemoryStoreService(): AgentMemoryStoreService
    {
        /** @var AgentMemoryStoreService $agentMemoryStoreService */
        $agentMemoryStoreService = DDDService::instance()->getService(AgentMemoryStoreService::class);
        return $agentMemoryStoreService;
    }

    protected function getAgentMemoryMCPPackage(): AgentMemoryMCPPackage
    {
        return new AgentMemoryMCPPackage();
    }
}
