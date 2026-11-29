<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;

/**
 * Optional for a {@see DriveAgentConnectionAdapter}: the provider copies a file itself (Google `files.copy`), no byte
 * passes our servers. The batch copy ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService::STEP_COPY_BATCH})
 * takes this way for a source of the SAME connection; without it the bytes are downloaded and uploaded again.
 */
interface CopyingDriveAgentConnectionAdapter
{
    /** Copies the file `$itemId` into `$parentFolderId` under `$name`; answers the copy */
    public function copyDriveItem(string $itemId, string $parentFolderId, string $name): AgentConnectionDriveItem;
}
