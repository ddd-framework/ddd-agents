<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * An owner message that arrived while a turn ran: the turn it arrived in, the turn that took it up and the note that
 * handed it to the model.
 */
class AgentTraceQueuedOwnerMessageFact extends ValueObject
{
    /** @var int The position of the message in the conversation (`indexInConversation`) */
    public int $messageIndex = 0;

    /** @var int The position of the turn it arrived in, from 0 */
    public int $arrivedTurnPosition = 0;

    /** @var int|null The position of the turn that took it up, from 0; null while none has */
    public ?int $handledTurnPosition = null;

    /** @var int|null The note of the platform that handed it to the model */
    public ?int $foldSignalMessageId = null;

    /**
     * @param int $messageIndex
     * @return string
     */
    public static function buildUniqueKeyOfMessageIndex(int $messageIndex): string
    {
        return static::uniqueKeyStatic('message' . $messageIndex);
    }

    /** @return string The position of the message: one fact per message */
    public function uniqueKey(): string
    {
        return static::buildUniqueKeyOfMessageIndex($this->messageIndex);
    }
}
