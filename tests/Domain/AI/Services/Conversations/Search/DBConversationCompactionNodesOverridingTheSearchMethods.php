<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Repo\DB\Conversations\Compaction\DBConversationCompactionNodes;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;

/** A host's compaction node repository that overrides the search methods with their signatures of 2.8.x. */
class DBConversationCompactionNodesOverridingTheSearchMethods extends DBConversationCompactionNodes
{
    /** @var string[] The overridden methods the package called, in order */
    public array $calledMethodNames = [];

    public function findSimilarAcrossConversationsByEmbedding(
        Account $account,
        TextEmbedding $queryEmbedding,
        int $limit = 20,
        array $searchableAgentSpaceIds = []
    ): ?AIConversationCompactionNodes {
        $this->calledMethodNames[] = __FUNCTION__;
        return AIConversationCompactionNodes::newInstance();
    }

    public function buildVectorSearchQueryBuilderForConversationsOfAccount(
        Account $account,
        TextEmbedding $queryEmbedding,
        int $limit,
        array $searchableAgentSpaceIds = []
    ): DoctrineQueryBuilder {
        return parent::buildVectorSearchQueryBuilderForConversationsOfAccount($account, $queryEmbedding, $limit, $searchableAgentSpaceIds);
    }
}
