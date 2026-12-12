<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Recall\AIConversationSearchGroup;
use DDD\Domain\AI\Entities\Conversations\Recall\SemanticSearchHit;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\Common\Entities\Accounts\Account;

/**
 * A host's search service that overrides the search methods with their signatures of 2.8.x: it must keep compiling
 * (the history filter came as new `…WithHistoryFilter()` methods), and the unfiltered search must still reach it.
 */
class SemanticSearchServiceOverridingTheSearchMethods extends SemanticSearchService
{
    /** @var string[] The overridden methods the package called, in order */
    public array $calledMethodNames = [];

    /**
     * @param int[] $searchableAgentSpaceIds
     * @return SemanticSearchHit[]
     */
    public function searchAcrossConversations(
        Account $account,
        string $query,
        int $limit = 5,
        int $excerptChars = 0,
        array $searchableAgentSpaceIds = []
    ): array {
        $this->calledMethodNames[] = __FUNCTION__;
        return [];
    }

    /** @return AIConversationSearchGroup[] */
    public function searchAcrossConversationsGrouped(Account $account, string $query, int $limit = 5, int $excerptChars = self::DEFAULT_EXCERPT_CHARS): array
    {
        $this->calledMethodNames[] = __FUNCTION__;
        return parent::searchAcrossConversationsGrouped($account, $query, $limit, $excerptChars);
    }

    /**
     * @param int[] $searchableAgentSpaceIds
     * @return SemanticSearchHit[]
     */
    protected function searchAcrossConversationsInScope(
        Account $account,
        string $query,
        int $limit,
        int $excerptChars,
        array $searchableAgentSpaceIds
    ): array {
        $this->calledMethodNames[] = __FUNCTION__;
        return [];
    }

    /**
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function findMessagesSimilarAcrossConversations(Account $account, TextEmbedding $queryEmbedding, int $overFetch, array $searchableAgentSpaceIds = []): array
    {
        $this->calledMethodNames[] = __FUNCTION__;
        return [];
    }

    /**
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function findMessagesByKeywordAcrossConversations(Account $account, string $query, int $overFetch, array $searchableAgentSpaceIds = []): array
    {
        $this->calledMethodNames[] = __FUNCTION__;
        return [];
    }

    /**
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function expandNodeRegionsToMessagesAcrossConversations(Account $account, TextEmbedding $queryEmbedding, int $overFetch, array $searchableAgentSpaceIds = []): array
    {
        $this->calledMethodNames[] = __FUNCTION__;
        return [];
    }

    /**
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function expandNodeRegionsToMessagesAcrossConversationsInScope(Account $account, TextEmbedding $queryEmbedding, int $overFetch, array $searchableAgentSpaceIds): array
    {
        $this->calledMethodNames[] = __FUNCTION__;
        return [];
    }

    /**
     * The new leg methods without a filter, callable from the test.
     *
     * @return string[] the overridden methods each reached
     */
    public function callTheLegsWithoutAHistoryFilter(Account $account, TextEmbedding $queryEmbedding): array
    {
        $this->calledMethodNames = [];
        $this->findMessagesSimilarAcrossConversationsWithHistoryFilter($account, $queryEmbedding, 5, [], null);
        $this->findMessagesByKeywordAcrossConversationsWithHistoryFilter($account, 'bicycle', 5, [], null);
        $this->expandNodeRegionsToMessagesAcrossConversationsWithHistoryFilter($account, $queryEmbedding, 5, [], null);
        return $this->calledMethodNames;
    }
}
