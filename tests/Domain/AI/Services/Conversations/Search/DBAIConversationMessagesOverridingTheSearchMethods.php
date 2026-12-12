<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;

/** A host's message repository that overrides the search methods with their signatures of 2.8.x. */
class DBAIConversationMessagesOverridingTheSearchMethods extends DBAIConversationMessages
{
    /** @var string[] The overridden methods the package called, in order */
    public array $calledMethodNames = [];

    public function findSimilarAcrossConversationsByEmbedding(
        Account $account,
        TextEmbedding $queryEmbedding,
        int $limit = 20,
        array $searchableAgentSpaceIds = []
    ): ?AIConversationMessages {
        $this->calledMethodNames[] = __FUNCTION__;
        return AIConversationMessages::newInstance();
    }

    public function buildVectorSearchQueryBuilderForConversationsOfAccount(
        Account $account,
        TextEmbedding $queryEmbedding,
        int $limit,
        array $searchableAgentSpaceIds = []
    ): DoctrineQueryBuilder {
        return parent::buildVectorSearchQueryBuilderForConversationsOfAccount($account, $queryEmbedding, $limit, $searchableAgentSpaceIds);
    }

    public function findByKeywordAcrossConversations(Account $account, string $query, int $limit = 20, array $searchableAgentSpaceIds = []): ?AIConversationMessages
    {
        $this->calledMethodNames[] = __FUNCTION__;
        return AIConversationMessages::newInstance();
    }

    public function buildKeywordSearchMessageIdsQueryBuilderForConversationsOfAccount(
        Account $account,
        string $query,
        int $limit,
        array $searchableAgentSpaceIds = []
    ): DoctrineQueryBuilder {
        return parent::buildKeywordSearchMessageIdsQueryBuilderForConversationsOfAccount($account, $query, $limit, $searchableAgentSpaceIds);
    }

    protected function restrictToConversationsOfAccount(DoctrineQueryBuilder $queryBuilder, Account $account, array $searchableAgentSpaceIds = []): void
    {
        parent::restrictToConversationsOfAccount($queryBuilder, $account, $searchableAgentSpaceIds);
    }
}
