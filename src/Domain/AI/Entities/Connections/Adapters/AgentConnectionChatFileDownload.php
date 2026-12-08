<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The bytes of one file posted in a chat workspace, read with the connection's token under a size cap; never stored
 * as such. The name is the provider's (foreign: the caller cuts and escapes it); the bytes are never serialized.
 */
class AgentConnectionChatFileDownload extends ValueObject
{
    /** @var string The file name the provider names (foreign) */
    public string $name = '';

    /** @var string The bytes */
    protected string $content = '';

    public static function fromNameAndContent(string $name, string $content): static
    {
        $chatFileDownload = new static();
        $chatFileDownload->name = $name;
        $chatFileDownload->content = $content;
        return $chatFileDownload;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getSizeBytes(): int
    {
        return strlen($this->content);
    }
}
