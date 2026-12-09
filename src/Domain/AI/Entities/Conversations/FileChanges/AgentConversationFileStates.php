<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The states the drive answered for a page of a conversation's files, by reference key.
 *
 * @property AgentConversationFileState[] $elements
 * @method AgentConversationFileState[] getElements()
 * @method AgentConversationFileState|null first()
 * @method AgentConversationFileState|null getByUniqueKey(string $uniqueKey)
 */
class AgentConversationFileStates extends ObjectSet
{
    public function findOfReferenceKey(string $referenceKey): ?AgentConversationFileState
    {
        return $this->getByUniqueKey($referenceKey);
    }

    /** How many of the given keys the drive has not released (pending scan, blocked, quarantined) */
    public function countNotReleased(): int
    {
        $notReleasedCount = 0;
        foreach ($this->getElements() as $agentConversationFileState) {
            if ($agentConversationFileState->isNotReleased()) {
                $notReleasedCount++;
            }
        }
        return $notReleasedCount;
    }
}
