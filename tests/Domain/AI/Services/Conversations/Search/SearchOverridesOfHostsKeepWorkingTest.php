<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Search;

use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The history filter of the search across conversations came as new `…WithHistoryFilter()` methods: a host's
 * subclass that overrides the search methods with their earlier signatures still compiles, and the search without a
 * filter still reaches its overrides.
 */
class SearchOverridesOfHostsKeepWorkingTest extends UnitTestCase
{
    public function testSubclassesWithTheEarlierSignaturesCompile(): void
    {
        self::assertTrue(class_exists(SemanticSearchServiceOverridingTheSearchMethods::class));
        self::assertTrue(class_exists(DBAIConversationMessagesOverridingTheSearchMethods::class));
        self::assertTrue(class_exists(DBConversationCompactionNodesOverridingTheSearchMethods::class));
    }

    public function testTheSearchWithoutAFilterReachesTheOverridesOfTheService(): void
    {
        $semanticSearchService = new SemanticSearchServiceOverridingTheSearchMethods();
        $account = $this->buildAccount();

        self::assertSame(
            ['findMessagesSimilarAcrossConversations', 'findMessagesByKeywordAcrossConversations', 'expandNodeRegionsToMessagesAcrossConversations'],
            $semanticSearchService->callTheLegsWithoutAHistoryFilter($account, new TextEmbedding([1.0]))
        );

        $semanticSearchService->calledMethodNames = [];
        $semanticSearchService->searchAcrossConversationsWithHistoryFilter($account, 'bicycle', 5, 0, [], null);
        $semanticSearchService->searchAcrossConversationsGroupedWithHistoryFilter($account, 'bicycle', 5, 0, null);
        $semanticSearchService->searchAcrossConversationsGrouped($account, 'bicycle');
        self::assertSame(
            ['searchAcrossConversations', 'searchAcrossConversations', 'searchAcrossConversationsGrouped', 'searchAcrossConversations'],
            $semanticSearchService->calledMethodNames
        );
    }

    public function testTheRepositoryLegsWithoutAFilterReachTheOverrides(): void
    {
        $account = $this->buildAccount();
        $messagesRepository = new DBAIConversationMessagesOverridingTheSearchMethods();
        $messagesRepository->findSimilarAcrossConversationsByEmbeddingWithHistoryFilter($account, new TextEmbedding([1.0]), 5, [], null);
        $messagesRepository->findByKeywordAcrossConversationsWithHistoryFilter($account, 'bicycle', 5, [], null);
        self::assertSame(['findSimilarAcrossConversationsByEmbedding', 'findByKeywordAcrossConversations'], $messagesRepository->calledMethodNames);

        $compactionNodesRepository = new DBConversationCompactionNodesOverridingTheSearchMethods();
        $compactionNodesRepository->findSimilarAcrossConversationsByEmbeddingWithHistoryFilter($account, new TextEmbedding([1.0]), 5, [], null);
        self::assertSame(['findSimilarAcrossConversationsByEmbedding'], $compactionNodesRepository->calledMethodNames);
    }

    protected function buildAccount(): Account
    {
        $account = new Account();
        $account->id = 10;
        return $account;
    }
}
