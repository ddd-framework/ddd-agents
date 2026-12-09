<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One file a download stored in a drive: its path in the own drive (or the mount it names), size, hash, type, the
 * browser's role and, when it differs from the slice's, its own source address. The drive package completes mount kind
 * and node ({@see \DDD\Domain\AI\Services\Conversations\FileChanges\AgentConversationFilesRecorder}).
 *
 * @phpstan-consistent-constructor
 */
class AgentConversationDownloadedFile extends ValueObject
{
    public string $path = '';

    public ?string $mountName = null;

    public ?int $driveNodeId = null;

    public ?int $sizeBytes = null;

    public ?string $sha256 = null;

    public ?string $contentType = null;

    /** @var string|null `image`, `stylesheet`, `manifest`, `pageText`, `logo`, `font`, `screenshot` … */
    public ?string $fileRole = null;

    /** @var string|null The file's own address (an image of the page); null takes the slice's */
    public ?string $sourceUrl = null;

    public static function of(string $path, ?string $fileRole = null, ?int $sizeBytes = null, ?string $contentType = null, ?string $sha256 = null, ?string $sourceUrl = null): static
    {
        $agentConversationDownloadedFile = new static();
        $agentConversationDownloadedFile->path = $path;
        $agentConversationDownloadedFile->fileRole = $fileRole;
        $agentConversationDownloadedFile->sizeBytes = $sizeBytes;
        $agentConversationDownloadedFile->contentType = $contentType;
        $agentConversationDownloadedFile->sha256 = $sha256;
        $agentConversationDownloadedFile->sourceUrl = $sourceUrl;
        return $agentConversationDownloadedFile;
    }
}
