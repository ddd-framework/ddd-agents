<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Embeddings;

use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Texts\Embeddings\AITextEmbeddingsService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\MathEntities\Vector;

/**
 * The text embedding service answering every text with one fixed vector, without a provider call. With
 * {@see $messageIdDeletedWhileEmbedding} set it deletes that message row before it answers: the delete that lands
 * while a queued embedding waits for its vector.
 */
class TextEmbeddingsServiceWithFixedVector extends AITextEmbeddingsService
{
    /** @var float The value every element of an answered vector holds */
    public const float ANSWERED_VECTOR_VALUE = 0.25;

    /** @var int How many texts were embedded */
    public int $embeddedTextCount = 0;

    /** @var int|null The message row deleted before the vector is answered */
    public ?int $messageIdDeletedWhileEmbedding = null;

    public function generateEmbeddingForText(string $content, int $dimensions = Vector::DIMENSION_OPENAI_EMBEDDING_SMALL): TextEmbedding
    {
        $this->embeddedTextCount++;
        if ($this->messageIdDeletedWhileEmbedding !== null) {
            EntityManagerFactory::getInstance()->getConnection()->executeStatement(
                'DELETE FROM ' . EntityManagerFactory::getDialect()->quote(DBAIConversationMessageModel::getTableName()) . ' WHERE id = ?',
                [$this->messageIdDeletedWhileEmbedding]
            );
        }
        return new TextEmbedding(array_fill(0, $dimensions, self::ANSWERED_VECTOR_VALUE));
    }
}
