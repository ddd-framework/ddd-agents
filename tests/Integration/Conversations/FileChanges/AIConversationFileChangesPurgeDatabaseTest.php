<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChangeModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Integration\Conversations\FileChanges\Support\DiffErasesRecordingFileChangesService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;
use ReflectionClass;

/**
 * The retention purge of the file changes on both engines: rows older than the retention go in batches with their
 * stored diffs, younger rows stay, and a conversation whose rows were purged reads as one without file changes.
 */
class AIConversationFileChangesPurgeDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 12;

    protected const int CONVERSATION_ID = 310;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'purge@example.test']);
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::CONVERSATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'runState' => AIConversationRunState::IDLE,
        ]);
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        PackageTestDatabaseSchema::recreateOnNextUse();
    }

    public function testRowsPastTheRetentionGoInBatchesWithTheirStoredDiffsAndYoungerRowsStay(): void
    {
        $oldCreated = (new DateTime())->modify('-200 days')->format('Y-m-d H:i:s');
        $youngCreated = (new DateTime())->modify('-10 days')->format('Y-m-d H:i:s');
        $this->insertFileChange(1, $oldCreated, 'agent-file-diffs/310/1.diff');
        $this->insertFileChange(2, $oldCreated, null);
        $this->insertFileChange(3, $oldCreated, 'agent-file-diffs/310/3.diff');
        $this->insertFileChange(4, $youngCreated, 'agent-file-diffs/310/4.diff');

        $fileChangesService = $this->buildDiffErasesRecordingService();
        $purge = $fileChangesService->purgeOlderThanDays(180, 2);

        self::assertSame(180, $purge->retentionDays);
        self::assertSame(3, $purge->deletedRowCount, 'three old rows, two batches');
        self::assertSame(2, $purge->erasedDiffCount);
        self::assertEqualsCanonicalizing(['agent-file-diffs/310/1.diff', 'agent-file-diffs/310/3.diff'], $fileChangesService->erasedDiffStorageKeys);
        $tableName = (string)DBAIConversationFileChangeModel::getTableName();
        self::assertNull($this->findStoredRow($tableName, 1));
        self::assertNull($this->findStoredRow($tableName, 3));
        self::assertNotNull($this->findStoredRow($tableName, 4), 'a younger row stays');
    }

    public function testAConversationWhoseRowsWerePurgedReadsAsOneWithoutFileChanges(): void
    {
        $this->insertFileChange(5, (new DateTime())->modify('-400 days')->format('Y-m-d H:i:s'), null);

        $fileChangesService = $this->buildDiffErasesRecordingService();
        self::assertSame(1, $fileChangesService->purgeOlderThanDays(365)->deletedRowCount);
        self::assertSame(0, $fileChangesService->purgeOlderThanDays(365)->deletedRowCount, 'a second run finds nothing');

        DoctrineEntityRegistry::clear();
        $conversation = AIConversation::newInstance();
        $conversation->id = self::CONVERSATION_ID;
        self::assertSame(0, $fileChangesService->findOfConversation($conversation)->count());
        self::assertSame(0, $fileChangesService->findOfConversationTree($conversation)->count());
    }

    protected function insertFileChange(int $id, string $created, ?string $diffStorageKey): void
    {
        $this->insertRow((string)DBAIConversationFileChangeModel::getTableName(), [
            'id' => $id,
            'aiConversationId' => self::CONVERSATION_ID,
            'rootConversationId' => self::CONVERSATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'source' => AIConversationFileChange::SOURCE_WEB,
            'changeType' => AIConversationFileChange::CHANGE_ADDED,
            'path' => 'downloads/example.com/file-' . $id . '.txt',
            'mountKind' => AIConversationFileChange::MOUNT_KIND_OWN_DRIVE,
            'diffStorageKey' => $diffStorageKey,
            'created' => $created,
            'updated' => $created,
        ]);
    }

    protected function buildDiffErasesRecordingService(): DiffErasesRecordingFileChangesService
    {
        /** @var DiffErasesRecordingFileChangesService $fileChangesService */
        $fileChangesService = (new ReflectionClass(DiffErasesRecordingFileChangesService::class))->newInstanceWithoutConstructor();
        return $fileChangesService;
    }
}
