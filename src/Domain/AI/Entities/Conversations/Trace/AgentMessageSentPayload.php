<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The payload of the model call that produced a message: the stored one when the conversation stored it, else one
 * rebuilt from the stored rows and today's prompt (credentials shortened either way).
 */
class AgentMessageSentPayload extends ValueObject
{
    /** @var int|null The message */
    public ?int $messageId = null;

    /** @var array The payload (the request as sent: `body` with the messages and the tools, `headers`) */
    public array $payload = [];

    /** @var bool Whether {@see $payload} is the stored one (false: rebuilt, it may differ from what was sent) */
    public bool $isStoredPayload = false;
}
