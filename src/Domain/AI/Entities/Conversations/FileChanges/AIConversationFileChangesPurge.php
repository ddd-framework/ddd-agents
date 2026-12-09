<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ValueObject;

/** What one retention purge of the file changes did: the rows it deleted and the stored diffs it erased with them */
class AIConversationFileChangesPurge extends ValueObject
{
    /** @var int The retention the purge applied, in days */
    public int $retentionDays = 0;

    /** @var int The file-change rows deleted */
    public int $deletedRowCount = 0;

    /** @var int The stored diffs of those rows erased from the object store */
    public int $erasedDiffCount = 0;

    public static function forRetentionDays(int $retentionDays): static
    {
        $aiConversationFileChangesPurge = new static();
        $aiConversationFileChangesPurge->retentionDays = $retentionDays;
        return $aiConversationFileChangesPurge;
    }
}
