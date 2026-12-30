<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Conversations;

use RuntimeException;

/**
 * Messages of the conversation were truncated after a compaction pass had read them
 * ({@see \DDD\Domain\AI\Services\Conversations\AIConversationCompactionService::persistCompactionNode()}): the node was
 * NOT written, its summary may tell about the pruned messages. The compaction service catches it and ends the pass; a
 * later pass reads the kept messages.
 */
class ConversationTruncatedDuringCompactionException extends RuntimeException
{
    public function __construct(public readonly int $conversationId)
    {
        parent::__construct('Messages of conversation ' . $conversationId . ' were truncated during its compaction — the compaction node was not written.');
    }
}
