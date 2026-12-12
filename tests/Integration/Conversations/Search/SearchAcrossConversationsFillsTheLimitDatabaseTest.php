<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Recall\AIConversationSearchGroup;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\MathEntities\Vector;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The search over all conversations answers up to `limit` conversations when that many hold the searched word, and
 * the same answer on every call, on both engines: one long chat that repeats the word does not fill the rerank window,
 * a message holding the word survives a rerank that prunes, equal scores and distances are cut at the limit by id.
 */
class SearchAcrossConversationsFillsTheLimitDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 10;

    /** The newest conversation: many messages with the word */
    protected const int LONG_CONVERSATION_ID = 100;

    protected const int LONG_CONVERSATION_MESSAGE_COUNT = 45;

    /** Conversations 1 to 12: one message with the word each */
    protected const int SHORT_CONVERSATION_COUNT = 12;

    protected const int GROUP_LIMIT = 10;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'searching@example.test']);
        foreach (range(1, self::SHORT_CONVERSATION_COUNT) as $conversationId) {
            $this->insertConversation($conversationId);
            $this->insertMessageWithVector($conversationId * 10, $conversationId, 'the bicycle tour');
        }
        $this->insertConversation(self::LONG_CONVERSATION_ID);
        foreach (range(1, self::LONG_CONVERSATION_MESSAGE_COUNT) as $messageNumber) {
            $this->insertMessageWithVector(1000 + $messageNumber, self::LONG_CONVERSATION_ID, 'the bicycle tour', $messageNumber);
        }
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testTheGroupedSearchAnswersTheLimitOfConversationsAlthoughOneChatRepeatsTheWordAndTheRerankPrunes(): void
    {
        $semanticSearchService = $this->buildSearchService();

        $searchGroups = $semanticSearchService->searchAcrossConversationsGrouped($this->buildAccount(), 'bicycle', self::GROUP_LIMIT);

        self::assertCount(self::GROUP_LIMIT, $searchGroups);
        foreach ($searchGroups as $searchGroup) {
            self::assertLessThanOrEqual(2, count($searchGroup->hits), 'at most two hits of one conversation');
        }
    }

    public function testTheSameSearchAnswersTheSameConversationsInTheSameOrder(): void
    {
        $semanticSearchService = $this->buildSearchService();

        $firstConversationIds = $this->getConversationIds($semanticSearchService->searchAcrossConversationsGrouped($this->buildAccount(), 'bicycle', self::GROUP_LIMIT));
        $secondConversationIds = $this->getConversationIds($semanticSearchService->searchAcrossConversationsGrouped($this->buildAccount(), 'bicycle', self::GROUP_LIMIT));

        self::assertSame($firstConversationIds, $secondConversationIds);
    }

    public function testEqualDistancesAndEqualKeywordScoresAreCutAtTheLimitByTheHigherId(): void
    {
        $messagesRepository = new DBAIConversationMessages();
        $vectorMessageIds = $this->getMessageIds($messagesRepository->findSimilarAcrossConversationsByEmbedding($this->buildAccount(), new TextEmbedding($this->buildVectorValues()), 5));
        $keywordMessageIds = $this->getMessageIds($messagesRepository->findByKeywordAcrossConversations($this->buildAccount(), 'bicycle', 5));

        self::assertSame([1045, 1044, 1043, 1042, 1041], $vectorMessageIds);
        self::assertSame([1045, 1044, 1043, 1042, 1041], $keywordMessageIds);
    }

    protected function buildSearchService(): SemanticSearchServiceWithFixedEmbeddingAndPruningRerank
    {
        $semanticSearchService = new SemanticSearchServiceWithFixedEmbeddingAndPruningRerank();
        $semanticSearchService->queryVectorValues = $this->buildVectorValues();
        return $semanticSearchService;
    }

    protected function buildAccount(): Account
    {
        $account = new Account();
        $account->id = self::ACCOUNT_ID;
        return $account;
    }

    protected function insertConversation(int $conversationId): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => $conversationId, 'accountId' => self::ACCOUNT_ID]);
    }

    /** @return float[] a vector of the stored dimension along the first axis */
    protected function buildVectorValues(): array
    {
        return array_replace(array_fill(0, Vector::DIMENSION_OPENAI_EMBEDDING_SMALL, 0.0), [1.0]);
    }

    protected function insertMessageWithVector(int $messageId, int $conversationId, string $text, int $indexInConversation = 0): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'role' => AIConversationMessage::ROLE_USER,
            'authorType' => AIConversationMessage::AUTHOR_USER,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'message' => $text,
        ]);
        $this->insertRow(DBAIConversationMessageEmbeddingModel::getTableName(), ['aiConversationMessageId' => $messageId]);
        EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAIConversationMessageEmbeddingModel::class . ' embeddingRow SET embeddingRow.embedding = VEC_FROM_TEXT(:vectorText)'
            . ' WHERE embeddingRow.aiConversationMessageId = :messageId'
        )->setParameters([
            'vectorText' => json_encode($this->buildVectorValues(), JSON_THROW_ON_ERROR),
            'messageId' => $messageId,
        ])->execute();
    }

    /** @return int[] The ids of the found messages, in the order found */
    protected function getMessageIds(?AIConversationMessages $foundMessages): array
    {
        $messageIds = [];
        foreach ($foundMessages?->getElements() ?? [] as $foundMessage) {
            $messageIds[] = (int)$foundMessage->id;
        }
        return $messageIds;
    }

    /**
     * @param AIConversationSearchGroup[] $searchGroups
     * @return int[]
     */
    protected function getConversationIds(array $searchGroups): array
    {
        return array_map(static fn (AIConversationSearchGroup $searchGroup): int => (int)$searchGroup->conversationId, $searchGroups);
    }
}
