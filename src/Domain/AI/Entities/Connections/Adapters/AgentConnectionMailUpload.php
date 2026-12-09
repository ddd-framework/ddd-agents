<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The bytes of one file of a mail, read from its file source right before the provider call; never stored, never
 * serialized (the bytes are read with {@see getContent()}). Since 0.41.0.
 */
class AgentConnectionMailUpload extends ValueObject
{
    /** @var string The plain file name the recipient sees */
    public string $fileName = '';

    /** @var string The content type measured by the file source */
    public string $contentType = 'application/octet-stream';

    /** @var string|null The Content-ID of a picture in the text; null for an attachment */
    public ?string $contentId = null;

    /** @var string The bytes */
    protected string $content = '';

    public static function fromNameContentAndType(string $fileName, string $content, string $contentType, ?string $contentId = null): static
    {
        $mailUpload = new static();
        $mailUpload->fileName = $fileName;
        $mailUpload->content = $content;
        $mailUpload->contentType = $contentType;
        $mailUpload->contentId = $contentId;
        return $mailUpload;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getSizeBytes(): int
    {
        return strlen($this->content);
    }

    public function isInlinePicture(): bool
    {
        return $this->contentId !== null && $this->contentId !== '';
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(spl_object_id($this));
    }
}
