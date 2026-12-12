<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Search;

use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\Common\Entities\Accounts\Account;

/**
 * The search service with a fixed query embedding and a rerank that keeps only the first candidates it is shown (a
 * model that prunes hard). Every statement against the database is the service's.
 */
class SemanticSearchServiceWithFixedEmbeddingAndPruningRerank extends SemanticSearchService
{
    /** @var float[] */
    public array $queryVectorValues = [];

    /** How many of the candidates the rerank keeps (the first ones, in the order shown) */
    public int $candidatesKeptByTheRerank = 3;

    protected function embedQuery(string $query): TextEmbedding
    {
        return new TextEmbedding($this->queryVectorValues);
    }

    /**
     * @param string[] $texts
     * @return int[]
     */
    public function rerankTextIndices(string $query, array $texts, ?Account $budgetAccount = null): array
    {
        $texts = array_slice(array_values($texts), 0, self::MAX_RERANK_CANDIDATES);
        return array_slice(array_keys($texts), 0, $this->candidatesKeptByTheRerank);
    }
}
