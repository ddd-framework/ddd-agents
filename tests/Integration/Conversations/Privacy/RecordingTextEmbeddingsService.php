<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Privacy;

use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Services\Texts\Embeddings\AITextEmbeddingsService;
use DDD\Domain\Common\Entities\MathEntities\Vector;

/**
 * The text embedding service answering every text with one fixed vector, without a provider call, and recording every
 * text it was given: a test proves no text of a private conversation ever reaches an embedding provider.
 */
class RecordingTextEmbeddingsService extends AITextEmbeddingsService
{
    /** @var float The value every element of an answered vector holds */
    public const float ANSWERED_VECTOR_VALUE = 0.25;

    /** @var string[] The texts handed over for an embedding, in call order */
    public array $embeddedTexts = [];

    public function generateEmbeddingForText(string $content, int $dimensions = Vector::DIMENSION_OPENAI_EMBEDDING_SMALL): TextEmbedding
    {
        $this->embeddedTexts[] = $content;
        return new TextEmbedding(array_fill(0, $dimensions, self::ANSWERED_VECTOR_VALUE));
    }
}
