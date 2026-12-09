<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileOrigin;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeDraft;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeDrafts;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChangeModel;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangeSchemaService;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;

/**
 * The download columns of the file changes (`sourceUrl`, `agentBackgroundJobId`, `fileRole`) on both engines: a
 * download is stored with its address, job and role and read back with them; and a host that deployed the code before
 * the DDL, without the three columns: the download is still recorded (the write leaves them out) and every read of the
 * file changes answers with the rows, the three fields null, instead of failing.
 */
class AIConversationFileChangesDownloadColumnsDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 11;

    protected const int CONVERSATION_ID = 300;

    protected function setUp(): void
    {
        parent::setUp();
        $this->getFileChangeSchemaService()->forgetProbedSchema();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'first@example.test']);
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
        $this->getFileChangeSchemaService()->forgetProbedSchema();
    }

    public function testADownloadIsStoredAndReadBackWithAddressJobAndRole(): void
    {
        self::assertTrue($this->getFileChangeSchemaService()->areDownloadColumnsAvailable());

        $recordedFileChanges = $this->recordDownload();

        $storedRow = $this->findStoredRow((string)DBAIConversationFileChangeModel::getTableName(), (int)$recordedFileChanges->first()->id);
        self::assertSame('example.com/logo.svg', $storedRow['sourceUrl']);
        self::assertSame('logo', $storedRow['fileRole']);
        self::assertSame(33, (int)$storedRow['agentBackgroundJobId']);
        $readFileChange = $this->findFileChangesOfConversation()->first();
        self::assertInstanceOf(AIConversationFileChange::class, $readFileChange);
        self::assertSame('example.com/logo.svg', $readFileChange->sourceUrl);
        self::assertSame(33, $readFileChange->agentBackgroundJobId);
        self::assertSame('logo', $readFileChange->fileRole);
    }

    public function testBeforeTheDdlADownloadIsRecordedAndReadWithoutTheDownloadColumns(): void
    {
        $this->dropTheDownloadColumns();
        $this->getFileChangeSchemaService()->forgetProbedSchema();
        self::assertFalse($this->getFileChangeSchemaService()->areDownloadColumnsAvailable());

        $recordedFileChanges = $this->recordDownload();
        self::assertSame(1, $recordedFileChanges->count(), 'the write left the missing columns out');
        $storedRow = $this->findStoredRow((string)DBAIConversationFileChangeModel::getTableName(), (int)$recordedFileChanges->first()->id);
        self::assertSame('downloads/example.com/logo.svg', $storedRow['path']);
        self::assertArrayNotHasKey('sourceUrl', $storedRow);

        $readFileChanges = $this->findFileChangesOfConversation();
        self::assertSame(1, $readFileChanges->count(), 'the read selects only the columns the table has');
        $readFileChange = $readFileChanges->first();
        self::assertSame('downloads/example.com/logo.svg', $readFileChange->path);
        self::assertNull($readFileChange->sourceUrl ?? null);
        self::assertNull($readFileChange->agentBackgroundJobId ?? null);
        self::assertNull($readFileChange->fileRole ?? null);
        self::assertSame(1, $this->getFileChangesService()->findOfConversationTree($this->buildConversation())->count());
        self::assertInstanceOf(AIConversationFileChange::class, AIConversationFileChange::getService()->find((int)$readFileChange->id, false));
    }

    protected function recordDownload(): AIConversationFileChanges
    {
        $agentConversationFileOrigin = new AgentConversationFileOrigin();
        $agentConversationFileOrigin->aiConversationId = self::CONVERSATION_ID;
        $agentConversationFileOrigin->toolCallId = 'call_1';
        $agentConversationFileOrigin->toolName = 'Browser.browserFindLogo';
        $agentConversationFileOrigin->accountId = self::ACCOUNT_ID;
        $agentConversationFileOrigin->agentBackgroundJobId = 33;
        $agentConversationFileOrigin->sourceUrl = 'https://example.com/logo.svg';
        $fileChangeDraft = AIConversationFileChangeDraft::forChange(AIConversationFileChange::SOURCE_WEB, AIConversationFileChange::CHANGE_DOWNLOADED, 'downloads/example.com/logo.svg', AIConversationFileChange::MOUNT_KIND_OWN_DRIVE);
        $fileChangeDraft->fileRole = 'logo';
        $fileChangeDrafts = new AIConversationFileChangeDrafts();
        $fileChangeDrafts->add($fileChangeDraft);
        $recordedFileChanges = $this->getFileChangesService()->recordFileChangesOfOrigin($agentConversationFileOrigin, $fileChangeDrafts);
        DoctrineEntityRegistry::clear();
        return $recordedFileChanges;
    }

    protected function findFileChangesOfConversation(): AIConversationFileChanges
    {
        DoctrineEntityRegistry::clear();
        return $this->getFileChangesService()->findOfConversation($this->buildConversation());
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = self::CONVERSATION_ID;
        return $conversation;
    }

    protected function dropTheDownloadColumns(): void
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        foreach (AIConversationFileChangeSchemaService::DOWNLOAD_COLUMNS as $downloadColumn) {
            $connection->executeStatement('ALTER TABLE ' . $connection->quoteIdentifier((string)DBAIConversationFileChangeModel::getTableName()) . ' DROP COLUMN ' . $connection->quoteIdentifier($downloadColumn));
        }
    }

    protected function getFileChangeSchemaService(): AIConversationFileChangeSchemaService
    {
        /** @var AIConversationFileChangeSchemaService $aiConversationFileChangeSchemaService */
        $aiConversationFileChangeSchemaService = DDDService::instance()->getService(AIConversationFileChangeSchemaService::class);
        return $aiConversationFileChangeSchemaService;
    }

    protected function getFileChangesService(): AIConversationFileChangesService
    {
        /** @var AIConversationFileChangesService $aiConversationFileChangesService */
        $aiConversationFileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        return $aiConversationFileChangesService;
    }
}
