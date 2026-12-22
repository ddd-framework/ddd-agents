<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNode;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Repo\DB\Conversations\Compaction\DBAIConversationCompactionNodeModel;
use DDD\Domain\AI\Repo\DB\Conversations\Compaction\DBConversationCompactionNodes;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\MathEntities\Vector;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use ReflectionMethod;

/**
 * The compaction-node leg resolves its matched nodes to their best messages in a fixed number of queries (one range
 * query for the nodes and one load of the kept messages), not one query per node, and keeps exactly the messages the
 * query per node kept, in the same order, on both engines: overlapping ranges (a roll-up over its leaves), equal
 * distances cut by the higher id, a truncated and an unembedded message, and the conversation of another account in a
 * searchable space whose nodes keep only its dialogue.
 */
class CompactionNodeLegReadsItsMessagesInFewQueriesDatabaseTest extends DatabaseTestCase
{
    protected const int ACTING_ACCOUNT_ID = 10;
    protected const int OTHER_ACCOUNT_ID = 20;
    protected const int OWN_SPACE_ID = 50;
    protected const int SEARCHABLE_SPACE_ID = 60;

    protected const int FIRST_OWN_CONVERSATION_ID = 1;
    protected const int SECOND_OWN_CONVERSATION_ID = 2;
    protected const int OTHER_ACCOUNT_CONVERSATION_ID = 3;

    /** Messages 0 to 11 of each conversation */
    protected const int MESSAGES_PER_CONVERSATION = 12;

    /** @var array<int, int[]> The nodes of the fixture: id => [conversation, from index, to index, tenths of the first axis] */
    protected const array NODES = [
        901 => [self::FIRST_OWN_CONVERSATION_ID, 0, 5, 9],
        902 => [self::FIRST_OWN_CONVERSATION_ID, 3, 11, 8],
        903 => [self::FIRST_OWN_CONVERSATION_ID, 0, 11, 7],
        904 => [self::SECOND_OWN_CONVERSATION_ID, 0, 3, 6],
        905 => [self::SECOND_OWN_CONVERSATION_ID, 4, 11, 9],
        906 => [self::OTHER_ACCOUNT_CONVERSATION_ID, 0, 11, 8],
        907 => [self::OTHER_ACCOUNT_CONVERSATION_ID, 2, 6, 5],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACTING_ACCOUNT_ID, 'email' => 'acting@example.test']);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::OTHER_ACCOUNT_ID, 'email' => 'other@example.test']);
        $this->insertAgentSpaceRow(['id' => self::OWN_SPACE_ID, 'accountId' => self::ACTING_ACCOUNT_ID]);
        $this->insertAgentSpaceRow(['id' => self::SEARCHABLE_SPACE_ID, 'accountId' => self::OTHER_ACCOUNT_ID]);
        $this->insertConversation(self::FIRST_OWN_CONVERSATION_ID, self::ACTING_ACCOUNT_ID, self::OWN_SPACE_ID);
        $this->insertConversation(self::SECOND_OWN_CONVERSATION_ID, self::ACTING_ACCOUNT_ID, self::OWN_SPACE_ID);
        $this->insertConversation(self::OTHER_ACCOUNT_CONVERSATION_ID, self::OTHER_ACCOUNT_ID, self::SEARCHABLE_SPACE_ID);
        foreach ([self::FIRST_OWN_CONVERSATION_ID, self::SECOND_OWN_CONVERSATION_ID, self::OTHER_ACCOUNT_CONVERSATION_ID] as $conversationId) {
            for ($index = 0; $index < self::MESSAGES_PER_CONVERSATION; $index++) {
                $messageId = $conversationId * 100 + $index;
                // every third message of the other account's conversation is a tool row: no dialogue
                $isDialogue = $conversationId !== self::OTHER_ACCOUNT_CONVERSATION_ID || $index % 3 !== 0;
                // the distances repeat (index modulo 4): equal distances are cut by the higher id
                $firstAxisTenths = 10 - ($index % 4) - ($conversationId === self::SECOND_OWN_CONVERSATION_ID ? 1 : 0);
                $this->insertMessage($messageId, $conversationId, $index, $isDialogue, $index === 7 ? null : $firstAxisTenths / 10);
            }
        }
        // the nearest message of the first conversation is cut off: never a hit
        $this->truncateMessage(self::FIRST_OWN_CONVERSATION_ID * 100 + 4);
        foreach (self::NODES as $nodeId => [$conversationId, $fromIndex, $toIndex, $firstAxisTenths]) {
            $this->insertNode($nodeId, $conversationId, $fromIndex, $toIndex, $firstAxisTenths / 10);
        }
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testTheNodeLegKeepsTheMessagesOfOneQueryPerNodeInTwoQueries(): void
    {
        $semanticSearchService = $this->getSemanticSearchService();
        $searchableAgentSpaceIds = [self::SEARCHABLE_SPACE_ID];

        $expandedMessageIds = $this->getMessageIds($this->invokeNodeLeg($semanticSearchService, $searchableAgentSpaceIds));

        self::assertSame($this->findMessageIdsOfOneQueryPerNode($searchableAgentSpaceIds), $expandedMessageIds);
        self::assertCount(count(self::NODES) * SemanticSearchService::MESSAGES_PER_NODE, $expandedMessageIds, 'every node keeps its messages');
        self::assertNotContains(self::FIRST_OWN_CONVERSATION_ID * 100 + 4, $expandedMessageIds, 'a truncated message is no hit');
        foreach ([0, 3, 6, 9] as $toolRowIndex) {
            self::assertNotContains(self::OTHER_ACCOUNT_CONVERSATION_ID * 100 + $toolRowIndex, $expandedMessageIds, 'another account\'s tool row is no hit');
        }
        self::assertSame(2, $semanticSearchService->getMessageQueryCountOfLastNodeResolution(), 'one range query and one load for seven nodes');
    }

    public function testWithoutSearchableSpacesTheNodeLegKeepsTheAccountsMessagesAsBefore(): void
    {
        $semanticSearchService = $this->getSemanticSearchService();

        $expandedMessageIds = $this->getMessageIds($this->invokeNodeLeg($semanticSearchService, []));

        self::assertSame($this->findMessageIdsOfOneQueryPerNode([]), $expandedMessageIds);
        foreach ($expandedMessageIds as $expandedMessageId) {
            self::assertNotSame(self::OTHER_ACCOUNT_CONVERSATION_ID, intdiv($expandedMessageId, 100), 'only the account\'s conversations');
        }
        self::assertSame(2, $semanticSearchService->getMessageQueryCountOfLastNodeResolution());
    }

    public function testTheNodeLegWithinOneConversationKeepsTheMessagesAsBefore(): void
    {
        $semanticSearchService = $this->getSemanticSearchService();
        $nodeLeg = new ReflectionMethod($semanticSearchService, 'expandNodeRegionsToMessages');
        $queryEmbedding = $this->buildQueryEmbedding();

        $expandedMessageIds = $this->getMessageIds($nodeLeg->invoke($semanticSearchService, $queryEmbedding, self::FIRST_OWN_CONVERSATION_ID, 40));

        $expectedMessageIds = [];
        foreach ((new DBConversationCompactionNodes())->findSimilarByEmbedding($queryEmbedding, self::FIRST_OWN_CONVERSATION_ID, 40)?->getElements() ?? [] as $node) {
            $expectedMessageIds = [...$expectedMessageIds, ...$this->findMessageIdsOfNode($queryEmbedding, $node, false)];
        }
        self::assertSame($expectedMessageIds, $expandedMessageIds);
        self::assertSame(2, $semanticSearchService->getMessageQueryCountOfLastNodeResolution());
    }

    public function testTheTimingsOfASearchCountTheNodesAndTheFewMessageQueries(): void
    {
        $semanticSearchService = new SemanticSearchServiceWithFixedEmbeddingAndPruningRerank();
        $semanticSearchService->queryVectorValues = $this->buildVectorValues(1.0);
        $semanticSearchService->candidatesKeptByTheRerank = 50;

        $semanticSearchService->searchAcrossConversations($this->buildAccount(), 'bicycle', 5, 0, [self::SEARCHABLE_SPACE_ID]);

        $searchTimings = (string)$semanticSearchService->getTimingsOfLastSearchAcrossConversations()?->searchTimings;
        self::assertMatchesRegularExpression('/nodeLeg-vectorQuery;dur=\d+;n=' . count(self::NODES) . '(,|$)/', $searchTimings);
        self::assertMatchesRegularExpression('/nodeLeg-messageQueries;dur=\d+;n=2(,|$)/', $searchTimings, 'not one per node');
    }

    protected function getSemanticSearchService(): SemanticSearchService
    {
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        return $semanticSearchService;
    }

    /**
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function invokeNodeLeg(SemanticSearchService $semanticSearchService, array $searchableAgentSpaceIds): array
    {
        $nodeLeg = new ReflectionMethod($semanticSearchService, 'expandNodeRegionsToMessagesAcrossConversations');
        return $nodeLeg->invoke($semanticSearchService, $this->buildAccount(), $this->buildQueryEmbedding(), 40, $searchableAgentSpaceIds);
    }

    /**
     * What the node leg kept before the batching: the matched nodes in their order, each resolved by its own vector
     * query over its range (of another account's conversation the nearest 16 rows, of them the dialogue), at most two
     * messages per node.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return int[]
     */
    protected function findMessageIdsOfOneQueryPerNode(array $searchableAgentSpaceIds): array
    {
        $queryEmbedding = $this->buildQueryEmbedding();
        $nodes = (new DBConversationCompactionNodes())->findSimilarAcrossConversationsByEmbedding($this->buildAccount(), $queryEmbedding, 40, $searchableAgentSpaceIds);
        $messageIds = [];
        foreach ($nodes?->getElements() ?? [] as $node) {
            $isOfAnotherAccount = (int)$node->aiConversationId === self::OTHER_ACCOUNT_CONVERSATION_ID;
            $messageIds = [...$messageIds, ...$this->findMessageIdsOfNode($queryEmbedding, $node, $isOfAnotherAccount)];
        }
        return $messageIds;
    }

    /** @return int[] */
    protected function findMessageIdsOfNode(TextEmbedding $queryEmbedding, AIConversationCompactionNode $node, bool $isOfAnotherAccount): array
    {
        $messagesInRange = (new DBAIConversationMessages())->findSimilarByEmbedding(
            $queryEmbedding,
            (int)$node->aiConversationId,
            $isOfAnotherAccount ? SemanticSearchService::MESSAGES_PER_NODE * SemanticSearchService::OVERFETCH_FACTOR : SemanticSearchService::MESSAGES_PER_NODE,
            $node->coveredFromMessageIndex,
            $node->coveredToMessageIndex
        )?->getElements() ?? [];
        $messageIds = [];
        foreach ($messagesInRange as $message) {
            if ($isOfAnotherAccount && !$message->isDialogueText()) {
                continue;
            }
            if (count($messageIds) >= SemanticSearchService::MESSAGES_PER_NODE) {
                break;
            }
            $messageIds[] = (int)$message->id;
        }
        return $messageIds;
    }

    protected function buildAccount(): Account
    {
        $account = new Account();
        $account->id = self::ACTING_ACCOUNT_ID;
        return $account;
    }

    protected function buildQueryEmbedding(): TextEmbedding
    {
        return new TextEmbedding($this->buildVectorValues(1.0));
    }

    /** @return float[] a unit vector of the stored dimension: `$firstAxisValue` on the first axis, the rest on the second */
    protected function buildVectorValues(float $firstAxisValue): array
    {
        return array_replace(
            array_fill(0, Vector::DIMENSION_OPENAI_EMBEDDING_SMALL, 0.0),
            [$firstAxisValue, sqrt(max(0.0, 1.0 - $firstAxisValue * $firstAxisValue))]
        );
    }

    protected function insertConversation(int $conversationId, int $accountId, int $agentSpaceId): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => $conversationId, 'accountId' => $accountId, 'agentSpaceId' => $agentSpaceId]);
    }

    /** A message at `$indexInConversation`; `$firstAxisValue` null = no embedding row */
    protected function insertMessage(int $messageId, int $conversationId, int $indexInConversation, bool $isDialogue, ?float $firstAxisValue): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'role' => $isDialogue ? AIConversationMessage::ROLE_USER : AIConversationMessage::ROLE_ASSISTANT,
            'authorType' => AIConversationMessage::AUTHOR_USER,
            'messageType' => $isDialogue ? AIConversationMessage::MESSAGE_TEXT : AIConversationMessage::MESSAGE_TOOL_MESSAGE,
            'message' => 'the bicycle tour, part ' . $messageId,
        ]);
        if ($firstAxisValue === null) {
            return;
        }
        $this->insertRow(DBAIConversationMessageEmbeddingModel::getTableName(), ['aiConversationMessageId' => $messageId]);
        EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAIConversationMessageEmbeddingModel::class . ' embeddingRow SET embeddingRow.embedding = VEC_FROM_TEXT(:vectorText)'
            . ' WHERE embeddingRow.aiConversationMessageId = :messageId'
        )->setParameters([
            'vectorText' => json_encode($this->buildVectorValues($firstAxisValue), JSON_THROW_ON_ERROR),
            'messageId' => $messageId,
        ])->execute();
    }

    protected function truncateMessage(int $messageId): void
    {
        EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAIConversationMessageModel::class . ' message SET message.truncatedAt = :truncatedAt WHERE message.id = :messageId'
        )->setParameters(['truncatedAt' => '2026-12-01 10:00:00', 'messageId' => $messageId])->execute();
    }

    protected function insertNode(int $nodeId, int $conversationId, int $fromIndex, int $toIndex, float $firstAxisValue): void
    {
        $this->insertRow(DBAIConversationCompactionNodeModel::getTableName(), [
            'id' => $nodeId,
            'aiConversationId' => $conversationId,
            'level' => $toIndex - $fromIndex > 8 ? 1 : 0,
            'coveredFromMessageIndex' => $fromIndex,
            'coveredToMessageIndex' => $toIndex,
            'summaryText' => 'summary of node ' . $nodeId,
            'fromRawMessages' => 0,
        ]);
        EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAIConversationCompactionNodeModel::class . ' compactionNode SET compactionNode.summaryEmbedding = VEC_FROM_TEXT(:vectorText)'
            . ' WHERE compactionNode.id = :nodeId'
        )->setParameters([
            'vectorText' => json_encode($this->buildVectorValues($firstAxisValue), JSON_THROW_ON_ERROR),
            'nodeId' => $nodeId,
        ])->execute();
    }

    /**
     * @param AIConversationMessage[] $messages
     * @return int[] the ids in the order of the messages
     */
    protected function getMessageIds(array $messages): array
    {
        $messageIds = [];
        foreach ($messages as $message) {
            $messageIds[] = (int)$message->id;
        }
        return $messageIds;
    }
}
