<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeSettings;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangeSchemaService;
use DDD\Domain\AI\Services\Files\AgentTextDiffService;
use DDD\Tests\Agents\Support\Conversations\FixtureFileChangeSchemaService;
use DDD\Infrastructure\ObjectStorage\BasicObjectStorage;
use RuntimeException;
use Throwable;

/** The record of file changes without a database: rows, key updates and failures are kept in memory. */
class AIConversationFileChangesServiceKeepingRowsDouble extends AIConversationFileChangesService
{
    public AIConversationFileChangeSettings $settings;

    public ?BasicObjectStorage $objectStorage = null;

    /** @var AIConversationFileChange[][] the rows of every insert statement, in order */
    public array $insertStatements = [];

    /** @var string[] the storage key set on a row, by row id */
    public array $diffStorageKeysByFileChangeId = [];

    /** @var string[] the operation of every logged failure, in order */
    public array $loggedFailures = [];

    /** @var bool whether the next insert statement fails */
    public bool $failsNextInsert = false;

    protected int $lastInsertedId = 0;

    /** The probe of the download columns: present unless a test says otherwise */
    public FixtureFileChangeSchemaService $fileChangeSchemaService;

    public function __construct()
    {
        $this->settings = new AIConversationFileChangeSettings();
        $this->fileChangeSchemaService = new FixtureFileChangeSchemaService();
    }

    protected function getFileChangeSchemaService(): AIConversationFileChangeSchemaService
    {
        return $this->fileChangeSchemaService;
    }

    /** Forgets that an earlier test of the process found no table. */
    public static function forgetMissingTable(): void
    {
        static::$isTableMissingInThisProcess = false;
    }

    /** @param AIConversationFileChange[] $fileChanges */
    public function findDownloadColumnsOfRowsForTest(array $fileChanges): array
    {
        return $this->findDownloadColumnsOfRows($fileChanges);
    }

    public function getSettings(): AIConversationFileChangeSettings
    {
        return $this->settings;
    }

    protected function insertFileChange(AIConversationFileChange $fileChange): ?int
    {
        $this->insertFileChanges([$fileChange]);
        return ++$this->lastInsertedId;
    }

    protected function insertFileChanges(array $fileChanges): void
    {
        if ($this->failsNextInsert) {
            $this->failsNextInsert = false;
            throw new RuntimeException('the table is not there');
        }
        $this->insertStatements[] = $fileChanges;
    }

    protected function updateDiffStorageKey(AIConversationFileChange $fileChange, string $diffStorageKey): void
    {
        $this->diffStorageKeysByFileChangeId[(int)$fileChange->id] = $diffStorageKey;
    }

    protected function resolveObjectStorage(string $objectStorageName): ?BasicObjectStorage
    {
        return $this->objectStorage;
    }

    protected function findTextDiffService(): AgentTextDiffService
    {
        return new AgentTextDiffService();
    }

    protected function logRecordingFailure(Throwable $recordingFailure, string $operation, ?AgentToolCallProvenance $callProvenance): void
    {
        $this->loggedFailures[] = $operation;
    }

    protected function logStoreFailure(Throwable $storeFailure, string $operation, string $subject): void
    {
        $this->loggedFailures[] = 'store:' . $operation;
    }
}
