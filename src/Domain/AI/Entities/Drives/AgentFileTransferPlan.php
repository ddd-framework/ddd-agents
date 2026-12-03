<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A planned transfer ({@see \DDD\Domain\AI\Services\Drives\AgentFileTransfersService}): the target, every file as a
 * part (folders expanded with their structure, empty folders as `emptyFolderPaths`), and what was refused while planning.
 */
class AgentFileTransferPlan extends ValueObject
{
    public ?AgentDrivePath $targetPath = null;

    public AgentFileTransferParts $parts;

    /** @var string[] Sources refused while planning, with the reason */
    public array $refusedLines = [];

    /** @var int Folders expanded into their files */
    public int $expandedFolderCount = 0;

    /**
     * @var string[] Target folder paths (inside the target mount) of the source's EMPTY folders, in the order planned:
     * made as folders, since no file part would make them
     */
    public array $emptyFolderPaths = [];

    /**
     * @var bool The target's store runs the whole plan through its own gate ({@see \DDD\Domain\AI\Services\Drives\AgentDriveTransferTarget}):
     * the gate asks the one yes, the tool asks none of its own
     */
    public bool $isGatedTarget = false;

    public function __construct()
    {
        $this->parts = new AgentFileTransferParts();
    }

    /** The parts by target folder, in the order planned: one store call per folder */
    public function groupSourcePathsByTargetFolder(): AgentFileTransferFolders
    {
        $agentFileTransferFolders = new AgentFileTransferFolders();
        foreach ($this->parts->getElements() as $agentFileTransferPart) {
            if ($agentFileTransferPart->sourcePath !== null) {
                $agentFileTransferFolders->requireFolder($agentFileTransferPart->targetFolderPath)->sourcePaths->add($agentFileTransferPart->sourcePath);
            }
        }
        return $agentFileTransferFolders;
    }

    public function findSourcePaths(): AgentDrivePaths
    {
        $agentDrivePaths = new AgentDrivePaths();
        foreach ($this->parts->getElements() as $agentFileTransferPart) {
            if ($agentFileTransferPart->sourcePath !== null) {
                $agentDrivePaths->add($agentFileTransferPart->sourcePath);
            }
        }
        return $agentDrivePaths;
    }
}
