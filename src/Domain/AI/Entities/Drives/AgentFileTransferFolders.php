<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The target folders of a planned transfer, in the order planned, each once.
 *
 * @property AgentFileTransferFolder[] $elements
 * @method AgentFileTransferFolder|null getByUniqueKey(string $uniqueKey)
 * @method AgentFileTransferFolder[] getElements()
 */
class AgentFileTransferFolders extends ObjectSet
{
    /** The folder of that path, added when missing */
    public function requireFolder(string $targetFolderPath): AgentFileTransferFolder
    {
        $agentFileTransferFolder = $this->getByUniqueKey(AgentFileTransferFolder::uniqueKeyStatic($targetFolderPath));
        if ($agentFileTransferFolder === null) {
            $agentFileTransferFolder = new AgentFileTransferFolder();
            $agentFileTransferFolder->targetFolderPath = $targetFolderPath;
            $this->add($agentFileTransferFolder);
        }
        return $agentFileTransferFolder;
    }
}
