<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The bytes of one file of a chat post, read from its file source right before the upload; never stored. The bytes
 * are never serialized: they are read with {@see getContent()}.
 */
class AgentConnectionChatUpload extends ValueObject
{
    /** @var string The plain file name shown in the chat, unsafe characters escaped */
    public string $fileName = '';

    /** @var string The content type measured by the file source */
    public string $contentType = 'application/octet-stream';

    /** @var string The bytes */
    protected string $content = '';

    public static function fromNameContentAndType(string $fileName, string $content, string $contentType): static
    {
        $chatUpload = new static();
        $chatUpload->fileName = $fileName;
        $chatUpload->content = $content;
        $chatUpload->contentType = $contentType;
        return $chatUpload;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getSizeBytes(): int
    {
        return strlen($this->content);
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(spl_object_id($this));
    }
}
