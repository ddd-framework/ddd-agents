<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Privacy;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What one content privacy change of a conversation did
 * ({@see \DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentPrivacyChangeService::changeContentPrivacyOfConversation()}):
 * the conversations it converted (the root and its delegated children), the tables it wrote to and deleted from, and
 * the counts. Everything happened inside the caller's transaction; after the commit the caller compacts the tables
 * it names (`VACUUM FULL` on PostgreSQL, `OPTIMIZE TABLE` on MariaDB), so no old row version keeps the former form,
 * and erases the stored diffs it names
 * ({@see \DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentPrivacyChangeService::eraseStoredDiffsAfterCommit()}).
 * Never carries content.
 *
 * @phpstan-consistent-constructor
 */
class AIConversationContentPrivacyChangeResult extends ValueObject
{
    /** @var bool The direction: true = the content was made private, false = made open */
    public bool $madeContentPrivate = false;

    /** @var int[] The conversations converted: the root first, then its delegated children */
    public array $convertedConversationIds = [];

    /** @var string[] The tables a value was converted in or a key recalculated in */
    public array $writtenTableNames = [];

    /** @var string[] The tables rows were deleted from (or, for embedding columns, cleared in) */
    public array $deletedFromTableNames = [];

    /** @var int The stored values converted (text and JSON columns, one per column of a row) */
    public int $convertedValueCount = 0;

    /** @var int The keys and hashes built from text that were recalculated for the new state */
    public int $recalculatedKeyCount = 0;

    /** @var int The rows deleted (trace events, message embeddings, turn events and memories that met a key already held) */
    public int $deletedRowCount = 0;

    /** @var int The rows whose content the new state does not keep was cleared (embeddings, diff texts, write-call texts) */
    public int $clearedRowCount = 0;

    /** @var int The memories converted */
    public int $convertedMemoryCount = 0;

    /** @var int The converted memories retired because a current memory of their scope held their new dedup key */
    public int $retiredMemoryCount = 0;

    /** @var bool Whether the memories were left to the application (`$areMemoriesConverted` false) */
    public bool $memoriesLeftToTheApplication = false;

    /** @var string[] The keys of stored diffs of file changes to erase after the commit (going private only) */
    public array $diffStorageKeysToErase = [];

    public static function forDirection(bool $madeContentPrivate): static
    {
        $aiConversationContentPrivacyChangeResult = new static();
        $aiConversationContentPrivacyChangeResult->madeContentPrivate = $madeContentPrivate;
        return $aiConversationContentPrivacyChangeResult;
    }

    /** Notes that `$tableName` was written to */
    public function noteWrittenTable(string $tableName): void
    {
        if (!in_array($tableName, $this->writtenTableNames, true)) {
            $this->writtenTableNames[] = $tableName;
        }
    }

    /** Notes `$deletedRowCount` rows deleted from `$tableName` (nothing noted for 0) */
    public function noteDeletedRows(string $tableName, int $deletedRowCount): void
    {
        if ($deletedRowCount <= 0) {
            return;
        }
        $this->deletedRowCount += $deletedRowCount;
        if (!in_array($tableName, $this->deletedFromTableNames, true)) {
            $this->deletedFromTableNames[] = $tableName;
        }
    }

    /** Notes `$clearedRowCount` rows of `$tableName` whose content the new state does not keep was cleared */
    public function noteClearedRows(string $tableName, int $clearedRowCount): void
    {
        if ($clearedRowCount <= 0) {
            return;
        }
        $this->clearedRowCount += $clearedRowCount;
        if (!in_array($tableName, $this->deletedFromTableNames, true)) {
            $this->deletedFromTableNames[] = $tableName;
        }
    }

    /**
     * The tables the caller compacts after the commit: every table written to or deleted from, each once.
     *
     * @return string[]
     */
    public function getTableNamesToCompact(): array
    {
        return array_values(array_unique([...$this->writtenTableNames, ...$this->deletedFromTableNames]));
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
