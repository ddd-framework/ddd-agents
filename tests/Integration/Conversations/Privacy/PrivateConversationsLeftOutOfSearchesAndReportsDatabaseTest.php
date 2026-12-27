<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentConversationScorecardSelection;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Repo\DB\Conversations\Memories\DBAgentMemories;
use DDD\Domain\AI\Repo\DB\Conversations\Memories\DBAgentMemoryModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Services\Conversations\Quality\AgentConversationScorecardsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;

/**
 * Private conversations ({@see AIConversation::isContentPrivate()}) on MariaDB and PostgreSQL: the searches and reports
 * leave them out (recall candidates, the embedding backfill, the within-conversation searches, the memory search, the
 * scorecard selection, the report population, the tool response samples), an open conversation is found as before,
 * and a locked private conversation is not claimed by the turn drive (its turn stays owed, no attempt is counted).
 */
class PrivateConversationsLeftOutOfSearchesAndReportsDatabaseTest extends DatabaseTestCase
{
    public const int ACCOUNT_ID = 811;

    public const int OPEN_CONVERSATION_ID = 8101;

    public const int PRIVATE_CONVERSATION_ID = 8102;

    public const int OPEN_MESSAGE_ID = 81011;

    public const int PRIVATE_MESSAGE_ID = 81021;

    public const string PRIVATE_SETTINGS_JSON = '{"isContentPrivate":true}';

    protected ?Account $accountBefore = null;

    protected ReversibleAIConversationContentCodecService $contentCodec;

    protected function setUp(): void
    {
        parent::setUp();
        // private conversations are in use: the application replaced the codec
        $this->contentCodec = new ReversibleAIConversationContentCodecService();
        $this->replaceService(AIConversationContentCodecService::class, $this->contentCodec);
        $this->accountBefore = AuthService::instance()->getAccount();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'private@example.test']);
        $account = Account::newInstance();
        $account->id = self::ACCOUNT_ID;
        AuthService::instance()->setAccount($account);
        $this->insertConversationWithOneText(self::OPEN_CONVERSATION_ID, self::OPEN_MESSAGE_ID, null);
        $this->insertConversationWithOneText(self::PRIVATE_CONVERSATION_ID, self::PRIVATE_MESSAGE_ID, self::PRIVATE_SETTINGS_JSON);
    }

    protected function tearDown(): void
    {
        AuthService::instance()->setAccount($this->accountBefore);
        parent::tearDown();
    }

    public function testTheCodecReadsThePrivateMarkOfTheRow(): void
    {
        $aiConversationContentCodecService = $this->getAIConversationContentCodecService();

        self::assertTrue($aiConversationContentCodecService->isConversationContentPrivate(self::PRIVATE_CONVERSATION_ID));
        self::assertFalse($aiConversationContentCodecService->isConversationContentPrivate(self::OPEN_CONVERSATION_ID));
    }

    public function testTheRecallCandidatesHoldTheOpenConversationOnly(): void
    {
        $recallCandidates = (new DBAIConversations())->findRecallCandidatesOfAccount(self::ACCOUNT_ID, ['marker'], null, null, null, 10);

        self::assertSame([self::OPEN_CONVERSATION_ID], $this->collectIds($recallCandidates?->getElements() ?? []));
    }

    public function testTheEmbeddingBackfillNeverReturnsAMessageOfAPrivateConversation(): void
    {
        $unembeddedMessages = (new DBAIConversationMessages())->findUnembedded(100);

        self::assertSame([self::OPEN_MESSAGE_ID], $this->collectIds($unembeddedMessages?->getElements() ?? []));
    }

    public function testTheSearchesWithinAPrivateConversationFindNothing(): void
    {
        $dBAIConversationMessages = new DBAIConversationMessages();
        $queryEmbedding = new TextEmbedding();
        $queryEmbedding->vectorValues = [0.1, 0.2, 0.3];

        self::assertSame(0, $dBAIConversationMessages->findByKeyword('marker', self::PRIVATE_CONVERSATION_ID)?->count());
        self::assertSame(0, $dBAIConversationMessages->findSimilarByEmbedding($queryEmbedding, self::PRIVATE_CONVERSATION_ID)?->count());
    }

    public function testTheMemorySearchSkipsAMemoryStatedInAPrivateConversationAndTheScopeReadKeepsIt(): void
    {
        $this->insertMemoryRow(1, 'marker of the open chat', self::OPEN_MESSAGE_ID);
        $this->insertMemoryRow(2, 'marker of the private chat', self::PRIVATE_MESSAGE_ID);
        $this->insertMemoryRow(3, 'marker without a source', null);
        $dBAgentMemories = new DBAgentMemories();

        $foundContents = $this->collectContents($dBAgentMemories->findContainingText('marker', self::ACCOUNT_ID)?->getElements() ?? []);
        sort($foundContents);
        self::assertSame(['marker of the open chat', 'marker without a source'], $foundContents);
        self::assertSame(3, $dBAgentMemories->findCurrentMemoriesForScope(self::ACCOUNT_ID)?->count(), 'the application reads the current memories of the scope as before');
    }

    public function testTheScorecardSelectionLeavesThePrivateConversationOut(): void
    {
        /** @var AgentConversationScorecardsService $agentConversationScorecardsService */
        $agentConversationScorecardsService = DDDService::instance()->getService(AgentConversationScorecardsService::class);

        self::assertSame(
            [self::OPEN_CONVERSATION_ID],
            $agentConversationScorecardsService->findConversationIdsForSelection(AgentConversationScorecardSelection::createdSince('2026-01-01', 10))
        );
    }

    public function testATextReportLeavesThePrivateConversationOutAndACountKeepsIt(): void
    {
        foreach ([AgentConversationPopulationScope::unrestricted(), AgentConversationPopulationScope::ofConversationIds(AgentConversationPopulation::of(null, true), new DateTime('2026-03-01 00:00:00'), new DateTime('2026-03-31 23:59:59'), [self::OPEN_CONVERSATION_ID, self::PRIVATE_CONVERSATION_ID])] as $populationScope) {
            $memberConversationIds = $this->getDatabaseConnection()->fetchFirstColumn(
                'SELECT `id` FROM `' . DBAIConversationModel::getTableName() . '` WHERE ' . $populationScope->buildMembershipConditionSql('`id`', true) . ' ORDER BY `id`',
                $populationScope->getSqlParameters()
            );
            self::assertSame([self::OPEN_CONVERSATION_ID], array_map('intval', $memberConversationIds), 'a report that shows texts');
            $countedConversationIds = $this->getDatabaseConnection()->fetchFirstColumn(
                'SELECT `id` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` IN (' . self::OPEN_CONVERSATION_ID . ', ' . self::PRIVATE_CONVERSATION_ID . ') AND '
                . $populationScope->buildMembershipConditionSql('`id`') . ' ORDER BY `id`',
                $populationScope->getSqlParameters()
            );
            self::assertSame([self::OPEN_CONVERSATION_ID, self::PRIVATE_CONVERSATION_ID], array_map('intval', $countedConversationIds), 'counts and costs keep it');
        }
    }

    public function testTheToolResponseSamplesNeverPointAtAPrivateConversation(): void
    {
        foreach ([self::OPEN_CONVERSATION_ID, self::PRIVATE_CONVERSATION_ID] as $messageNumber => $conversationId) {
            $this->insertRow(DBAIConversationMessageModel::getTableName(), [
                'id' => 82000 + $messageNumber,
                'aiConversationId' => $conversationId,
                'indexInConversation' => 1,
                'created' => '2026-03-02 09:01:00',
                'role' => AIConversationMessage::ROLE_ASSISTANT,
                'authorType' => AIConversationMessage::AUTHOR_ASSISTANT,
                'messageType' => AIConversationMessage::MESSAGE_TOOL_CALL,
                'message' => '',
                'toolCall' => json_encode(['toolCallId' => 'call-' . $messageNumber, 'name' => 'search', 'result' => 'abcde']),
            ]);
        }

        $samples = (new DBAIConversationMessage())->findLargestToolResponseSamples('search', new DateTime('2026-03-01 00:00:00'), new DateTime('2026-03-31 23:59:59'))->getElements();

        self::assertCount(1, $samples);
        self::assertSame(self::OPEN_CONVERSATION_ID, $samples[0]->conversationId);
    }

    public function testALockedConversationOwingCompactionTakesNoPlaceOfTheBatch(): void
    {
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $this->getSqlDialect()->quote(DBAIConversationModel::getTableName()) . ' SET ' . $this->getSqlDialect()->quote('finalizedAt') . ' = ? WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
            ['2026-03-01 08:00:00', self::PRIVATE_CONVERSATION_ID]
        );
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $this->getSqlDialect()->quote(DBAIConversationModel::getTableName()) . ' SET ' . $this->getSqlDialect()->quote('finalizedAt') . ' = ? WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
            ['2026-03-01 09:00:00', self::OPEN_CONVERSATION_ID]
        );
        $this->contentCodec->lockedConversationIds = [self::PRIVATE_CONVERSATION_ID];
        /** @var \DDD\Domain\AI\Services\Conversations\AIConversationsService $aIConversationsService */
        $aIConversationsService = \DDD\Domain\AI\Entities\Conversations\AIConversation::getService();

        self::assertSame([self::OPEN_CONVERSATION_ID], $aIConversationsService->findFinalizedConversationIdsOwingCompletionCompaction(1), 'the older locked one is passed over');
        $this->contentCodec->lockedConversationIds = [];
        self::assertSame([self::PRIVATE_CONVERSATION_ID], $aIConversationsService->findFinalizedConversationIdsOwingCompletionCompaction(1), 'unlocked, it is first again');
    }

    public function testALockedPrivateConversationIsNotClaimedAndItsTurnStaysOwed(): void
    {
        $this->contentCodec->lockedConversationIds = [self::PRIVATE_CONVERSATION_ID];
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `runState` = ?, `agentTurnOwedAt` = ?, `resumeAttempts` = 1 WHERE `id` = ?',
            [AIConversationRunState::IDLE, '2026-03-02 09:05:00', self::PRIVATE_CONVERSATION_ID]
        );
        $privateConversation = AIConversation::getService()->find(self::PRIVATE_CONVERSATION_ID, useEntityRegistrCache: false);
        self::assertInstanceOf(AIConversation::class, $privateConversation);

        /** @var AIConversationAgentService $aIConversationAgentService */
        $aIConversationAgentService = DDDService::instance()->getService(AIConversationAgentService::class);
        $aIConversationAgentService->resumeConversationIfReady($privateConversation, async: false);

        $storedRow = $this->findStoredRow(DBAIConversationModel::getTableName(), self::PRIVATE_CONVERSATION_ID);
        self::assertSame(AIConversationRunState::IDLE, $storedRow['runState'], 'not claimed');
        self::assertNotNull($storedRow['agentTurnOwedAt'], 'the turn stays owed');
        self::assertSame(1, (int)$storedRow['resumeAttempts'], 'no attempt counted');
        self::assertNull($storedRow['runToken'] ?? null);
    }

    protected function insertConversationWithOneText(int $conversationId, int $messageId, ?string $contextRetentionSettingsJson): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => $conversationId,
            'created' => '2026-03-02 09:00:00',
            'accountId' => self::ACCOUNT_ID,
            'summary' => json_encode(['title' => 'marker topic ' . $conversationId, 'text' => 'about the marker']),
            'contextRetentionSettings' => $contextRetentionSettingsJson,
        ]);
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => 0,
            'created' => '2026-03-02 09:00:01',
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => AIConversationMessage::ROLE_USER,
            'message' => 'the marker text of ' . $conversationId,
        ]);
    }

    protected function insertMemoryRow(int $memoryNumber, string $content, ?int $sourceMessageId): void
    {
        $this->insertRow(DBAgentMemoryModel::getTableName(), [
            'id' => 83000 + $memoryNumber,
            'accountId' => self::ACCOUNT_ID,
            'memoryType' => AgentMemory::MEMORY_TYPE_FACT,
            'subject' => AgentMemory::SUBJECT_BUSINESS,
            'content' => $content,
            'source' => AgentMemory::SOURCE_USER_STATED,
            'contentHash' => AgentMemory::hashForContent($content),
            'scopeKey' => 'a:' . self::ACCOUNT_ID,
            'sourceMessageId' => $sourceMessageId,
        ]);
    }

    /**
     * @param object[] $entities
     * @return int[]
     */
    protected function collectIds(array $entities): array
    {
        $ids = [];
        foreach ($entities as $entity) {
            $ids[] = (int)$entity->id;
        }
        sort($ids);
        return $ids;
    }

    /**
     * @param AgentMemory[] $agentMemories
     * @return string[]
     */
    protected function collectContents(array $agentMemories): array
    {
        $contents = [];
        foreach ($agentMemories as $agentMemory) {
            $contents[] = $agentMemory->content;
        }
        return $contents;
    }

    protected function getAIConversationContentCodecService(): AIConversationContentCodecService
    {
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aiConversationContentCodecService;
    }
}
