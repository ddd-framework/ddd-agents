<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Memories;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What {@see \DDD\Domain\AI\Services\Conversations\Memories\AgentMemoryStoreService::undoMemoriesOfTruncatedMessages()}
 * changed: ids only, never a memory's text. All lists are empty when there was nothing (left) to undo.
 */
class AgentMemoriesTruncationUndoResult extends ValueObject
{
    /** @var int[] The memories learned from a truncated message that were current and are closed now */
    public array $retiredMemoryIds = [];

    /** @var int[] The memories those had superseded that are current again */
    public array $reopenedMemoryIds = [];

    /** @var int[] The superseded memories that stay closed because a current memory of the same scope holds the same content; they point at it now */
    public array $duplicateMemoryIds = [];

    /** @return bool Whether a stored memory was changed */
    public function hasChanges(): bool
    {
        return $this->retiredMemoryIds !== [] || $this->reopenedMemoryIds !== [] || $this->duplicateMemoryIds !== [];
    }
}
