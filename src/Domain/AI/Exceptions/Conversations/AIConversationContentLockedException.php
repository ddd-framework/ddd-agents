<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Conversations;

use RuntimeException;

/**
 * The content of a private conversation cannot be read or written now: the application holds no key for it at this
 * moment ({@see \DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService}). A control-flow
 * signal, never a failure of the conversation: the run, the reaper and the jobs skip such a conversation and leave its
 * owed work owed (no attempt is counted, no failure text reaches the chat, nothing is written in plain text). Not a DDD
 * HTTP exception: it must never surface as a 500.
 */
class AIConversationContentLockedException extends RuntimeException
{
    /** @var int|null The conversation whose content is locked */
    public ?int $conversationId = null;

    public static function forConversation(int $conversationId): static
    {
        $aiConversationContentLockedException = new static('The content of conversation ' . $conversationId . ' is locked: no key is available now');
        $aiConversationContentLockedException->conversationId = $conversationId;
        return $aiConversationContentLockedException;
    }
}
