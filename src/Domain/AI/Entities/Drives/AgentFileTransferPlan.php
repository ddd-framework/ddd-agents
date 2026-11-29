<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A planned transfer ({@see \DDD\Domain\AI\Services\Drives\AgentFileTransfersService}): the target, every file as a
 * part (folders expanded with their structure), and what was refused while planning.
 */
class AgentFileTransferPlan extends ValueObject
{
    public ?AgentDrivePath $targetPath = null;

    /** @var AgentFileTransferPart[] */
    public array $parts = [];

    /** @var string[] Sources refused while planning, with the reason */
    public array $refusedLines = [];

    /** @var int Folders expanded into their files */
    public int $expandedFolderCount = 0;

    /**
     * @var bool The target's store runs the whole plan through its own gate ({@see \DDD\Domain\AI\Services\Drives\AgentDriveTransferTarget}):
     * the gate asks the one yes, the tool asks none of its own
     */
    public bool $isGatedTarget = false;

    /**
     * The parts by target folder, in the order planned: one store call per folder.
     *
     * @return array<string, AgentDrivePath[]>
     */
    public function groupSourcePathsByTargetFolder(): array
    {
        $sourcePathsByTargetFolder = [];
        foreach ($this->parts as $agentFileTransferPart) {
            $sourcePathsByTargetFolder[$agentFileTransferPart->targetFolderPath][] = $agentFileTransferPart->sourcePath;
        }
        return $sourcePathsByTargetFolder;
    }

    /** @return AgentDrivePath[] */
    public function findSourcePaths(): array
    {
        return array_values(array_map(static fn (AgentFileTransferPart $agentFileTransferPart): AgentDrivePath => $agentFileTransferPart->sourcePath, $this->parts));
    }
}
