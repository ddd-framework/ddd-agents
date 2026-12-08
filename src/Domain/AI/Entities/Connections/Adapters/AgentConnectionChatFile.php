<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A file posted with a chat message (a Slack `files[]` entry). Every field is the poster's or the provider's and stays
 * untrusted: the name is shown escaped ({@see \DDD\Infrastructure\Untrusted\UnsafeNameCharacters}), the type and the
 * size are measured from the bytes when the file is read ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionChatFileSourceService}).
 */
class AgentConnectionChatFile extends ValueObject
{
    /** @var string The provider's file id (Slack `F…`) */
    public string $fileId = '';

    /** @var string The name the poster gave the file */
    public string $name = '';

    /** @var string|null The type the provider declares (never trusted for decoding) */
    public ?string $declaredContentType = null;

    /** @var int|null The size the provider declares, in bytes */
    public ?int $declaredSizeBytes = null;

    /** @var string|null Where the provider serves the bytes to the bot token (Slack `url_private`); never shown */
    public ?string $privateUrl = null;

    /**
     * @var string|null Where the file was stored for the conversation that took it (`drive/<id>`, the writer's upload
     * folder, like an upload of the admin chat); null = read from the chat on demand (`chatfile/…`)
     */
    public ?string $driveReference = null;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->fileId);
    }
}
