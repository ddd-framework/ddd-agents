<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A file the agent posts with a chat message: the reference of the file it comes from (`drive/<id>`, any registered
 * file source) and what the approval card shows. Never the bytes: a post is hashed and stored; the bytes are read
 * from the file source right before the upload ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionChatPostFilesService}).
 */
class AgentConnectionChatPostFile extends ValueObject
{
    /** @var string The file reference (`drive/812`, `images/901`, `chatfile/…`) */
    public string $reference = '';

    /** @var string The name shown in the chat, unsafe characters escaped */
    public string $name = '';

    public ?int $sizeBytes = null;

    public ?string $contentType = null;

    /** @var bool The application's flow rule wants a yes before this file reaches the channel */
    public bool $requiresOwnerConsent = false;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->reference);
    }
}
