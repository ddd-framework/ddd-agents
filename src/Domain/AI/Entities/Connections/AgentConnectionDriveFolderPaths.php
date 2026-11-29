<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/** The folders of one batch copy found or made so far, their provider id by path below the target folder ('' = the target) */
class AgentConnectionDriveFolderPaths extends ValueObject
{
    /** @var string[] Provider folder id by path below the target */
    public array $folderIdsByPath = [];

    public static function ofTargetFolder(string $targetFolderId): static
    {
        $agentConnectionDriveFolderPaths = new static();
        $agentConnectionDriveFolderPaths->folderIdsByPath[''] = $targetFolderId;
        return $agentConnectionDriveFolderPaths;
    }

    public function findFolderId(string $folderPath): ?string
    {
        return $this->folderIdsByPath[$folderPath] ?? null;
    }

    public function rememberFolderId(string $folderPath, string $folderId): void
    {
        $this->folderIdsByPath[$folderPath] = $folderId;
    }
}
