<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\Common\Entities\Accounts\Account;

/**
 * The search service with fixed answers of its legs: no database, no embedding provider, no model. The rerank keeps
 * the order it receives, the post-filters keep every candidate.
 */
class SemanticSearchServiceWithFixedLegs extends SemanticSearchService
{
    /** The conversations of these tests are open: no row is read for the private mark */
    protected function findPrivateConversationIdsAmong(array $conversationIds): array
    {
        return [];
    }

    /** @var AIConversationMessage[] What the message vector leg finds */
    public array $vectorMessages = [];

    /** @var AIConversationMessage[] What the node leg finds */
    public array $nodeMessages = [];

    /** @var AIConversationMessage[] What the keyword leg finds */
    public array $keywordMessages = [];

    protected function embedQueryOrEmptyEmbedding(string $query): TextEmbedding
    {
        return new TextEmbedding([1.0]);
    }

    public function openReaderRuleOfSearchScope(Account $readerAccount, array $searchableAgentSpaceIds): bool
    {
        return false;
    }

    protected function findMessagesSimilarAcrossConversations(Account $account, TextEmbedding $queryEmbedding, int $overFetch, array $searchableAgentSpaceIds = []): array
    {
        return $this->vectorMessages;
    }

    protected function expandNodeRegionsToMessagesAcrossConversations(Account $account, TextEmbedding $queryEmbedding, int $overFetch, array $searchableAgentSpaceIds = []): array
    {
        return $this->nodeMessages;
    }

    protected function findMessagesByKeywordAcrossConversations(Account $account, string $query, int $overFetch, array $searchableAgentSpaceIds = []): array
    {
        return $this->keywordMessages;
    }

    protected function withoutMessagesOfEvalRuns(array $messages): array
    {
        return $messages;
    }

    protected function withoutMessagesOfCustomerHiddenConversations(array $messages): array
    {
        return $messages;
    }

    public function rerankTextIndices(string $query, array $texts, ?Account $budgetAccount = null): array
    {
        return array_keys($texts);
    }
}
