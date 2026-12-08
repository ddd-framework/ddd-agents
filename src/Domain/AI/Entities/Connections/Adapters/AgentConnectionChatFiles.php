<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files of one chat message.
 *
 * @property AgentConnectionChatFile[] $elements
 * @method AgentConnectionChatFile[] getElements()
 * @method AgentConnectionChatFile|null first()
 * @method AgentConnectionChatFile|null getByUniqueKey(string $uniqueKey)
 */
class AgentConnectionChatFiles extends ObjectSet
{
    public function findByFileId(string $fileId): ?AgentConnectionChatFile
    {
        foreach ($this->getElements() as $chatFile) {
            if ($chatFile->fileId === $fileId) {
                return $chatFile;
            }
        }
        return null;
    }
}
