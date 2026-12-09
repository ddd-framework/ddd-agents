<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\FileChanges\Support;

use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;

/** The file-changes service with the erase of stored diffs recorded instead of reaching an object store */
class DiffErasesRecordingFileChangesService extends AIConversationFileChangesService
{
    /** @var string[] The diff keys the purge asked to erase */
    public array $erasedDiffStorageKeys = [];

    public function eraseStoredDiffsOfStorageKeys(array $diffStorageKeys): int
    {
        foreach ($diffStorageKeys as $diffStorageKey) {
            $this->erasedDiffStorageKeys[] = (string)$diffStorageKey;
        }
        return count($diffStorageKeys);
    }
}
