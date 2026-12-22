<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Search;

use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Exceptions\Texts\Embeddings\TextEmbeddingNotGeneratedException;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use Throwable;

/**
 * The search service whose embedding provider counts its calls per query text: no database, no provider. A query text
 * in `$failingQueryTexts` yields no vector.
 */
class SemanticSearchServiceCountingQueryEmbeddings extends SemanticSearchService
{
    /** @var array<string, int> embedding calls by query text */
    public array $embeddingCallCountsByQueryText = [];

    /** @var string[] */
    public array $failingQueryTexts = [];

    protected function embedQuery(string $query): TextEmbedding
    {
        $this->embeddingCallCountsByQueryText[$query] = ($this->embeddingCallCountsByQueryText[$query] ?? 0) + 1;
        if (in_array($query, $this->failingQueryTexts, true)) {
            throw new TextEmbeddingNotGeneratedException('no vector in this test', strlen($query));
        }
        return new TextEmbedding([1.0, (float)strlen($query)]);
    }

    protected function logVectorSearchFailure(Throwable $throwable, string $consequence): void
    {
    }

    public function embedQueryOrEmptyEmbeddingForTest(string $query): TextEmbedding
    {
        return $this->embedQueryOrEmptyEmbedding($query);
    }
}
