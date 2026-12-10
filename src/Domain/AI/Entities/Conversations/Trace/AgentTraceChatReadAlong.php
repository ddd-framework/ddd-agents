<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The messages of a chat channel the agent read along after a round without answering them (up to the next round):
 * how many, and who wrote the first one when.
 */
class AgentTraceChatReadAlong extends ValueObject
{
    /** @var int The messages read along */
    public int $messageCount = 0;

    /** @var string|null The name of the first one's author in the channel */
    public ?string $firstAuthorName = null;

    public ?DateTime $firstPostedAt = null;

    /** @var int|null The stored chat message of the first one (the place in the chat connection's view) */
    public ?int $firstThreadMessageId = null;

    /** @var int|null The index of the request row (in the conversation) the messages were read along after */
    public ?int $requestMessageIndex = null;

    public static function uniqueKeyForRequestIndex(?int $requestMessageIndex): string
    {
        return self::class . '_' . ($requestMessageIndex ?? '');
    }

    public function uniqueKey(): string
    {
        return $this->requestMessageIndex !== null ? static::uniqueKeyForRequestIndex($this->requestMessageIndex) : self::class . '_object_' . spl_object_id($this);
    }
}
