<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support;

use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;

/**
 * A codec for tests: "encrypts" by base64 of the field and the text (the field is bound in), unlocked unless the
 * conversation is listed as locked.
 */
class ReversibleAIConversationContentCodecService extends AIConversationContentCodecService
{
    /** @var int[] Conversations whose key is not available */
    public array $lockedConversationIds = [];

    protected function encryptContentOfConversation(int $conversationId, string $plainText, string $contentField): string
    {
        return base64_encode($conversationId . '|' . $contentField . '|' . $plainText);
    }

    protected function decryptContentOfConversation(int $conversationId, string $storedText, string $contentField): string
    {
        if (in_array($conversationId, $this->lockedConversationIds, true)) {
            throw AIConversationContentLockedException::forConversation($conversationId);
        }
        $storedParts = explode('|', (string)base64_decode($storedText, true), 3);
        if (count($storedParts) !== 3) {
            throw new \RuntimeException('not a ciphertext of this codec');
        }
        [$storedConversationId, $storedContentField, $plainText] = $storedParts;
        if ((int)$storedConversationId !== $conversationId || $storedContentField !== $contentField) {
            throw new \RuntimeException('additional data mismatch');
        }
        return $plainText;
    }

    protected function calculateKeyedHashOfConversationContent(int $conversationId, string $text): string
    {
        return hash_hmac('sha256', $text, 'test-key-of-conversation-' . $conversationId);
    }

    protected function calculateKeyedHashOfAgentSpaceMemoryContent(int $agentSpaceId, string $normalizedContent): string
    {
        return hash_hmac('sha256', $agentSpaceId . '|' . $normalizedContent, 'test-memory-key-of-space');
    }

    protected function isContentOfConversationUnlocked(int $conversationId): bool
    {
        return !in_array($conversationId, $this->lockedConversationIds, true);
    }
}
