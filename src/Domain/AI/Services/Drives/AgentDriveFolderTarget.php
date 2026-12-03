<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;

/**
 * Optional for an {@see AgentDriveStore}: makes a folder path in a mount without a file. {@see AgentFileTransfersService}
 * uses it for the empty folders of a copied folder (a store without it leaves them out and names them); a gated target
 * ({@see AgentDriveTransferTarget}) gets them in its plan instead (`AgentFileTransferPlan::$emptyFolderPaths`).
 */
interface AgentDriveFolderTarget
{
    /**
     * The folder at `$folderPath` (inside the mount) found or made, with the caller's write right on the mount
     *
     * @return string the folder's workspace path
     * @throws NotFoundException|ForbiddenException|BadRequestException
     */
    public function ensureDriveFolder(AgentToolCallProvenance $callProvenance, AgentDriveMount $targetMount, string $folderPath): string;
}
