<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Libs\Connections\Google\GoogleDriveWorkspaceClient;

/** The drive client with the smallest chunk the provider accepts (256 KiB), so a test uploads in several chunks */
class SmallChunkGoogleDriveWorkspaceClient extends GoogleDriveWorkspaceClient
{
    public const int CHUNK_BYTES = 262144;

    protected function getResumableUploadChunkBytes(): int
    {
        return self::CHUNK_BYTES;
    }

    public function getDefaultResumableUploadChunkBytes(): int
    {
        return parent::getResumableUploadChunkBytes();
    }
}
