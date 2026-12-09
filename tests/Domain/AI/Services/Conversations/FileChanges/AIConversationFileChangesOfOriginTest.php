<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileOrigin;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeDraft;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeDrafts;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChangeModel;
use DDD\Tests\Agents\Support\Conversations\FixtureFileChangeSchemaService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Files a download stored outside the call's own process (a job's slice, the browser's sink) are recorded from their
 * origin: the conversation, the tool-call row, the job and the address; the three download columns
 * are written only when a row carries one and the table has them (a host before the additive DDL keeps working).
 */
class AIConversationFileChangesOfOriginTest extends UnitTestCase
{
    public function testTheOriginNamesCallRowJobAndAddressOfEveryDownloadedFile(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $agentConversationFileOrigin = new AgentConversationFileOrigin();
        $agentConversationFileOrigin->aiConversationId = 812;
        $agentConversationFileOrigin->rootConversationId = 800;
        $agentConversationFileOrigin->toolCallMessageId = 4711;
        $agentConversationFileOrigin->toolCallId = 'call_9';
        $agentConversationFileOrigin->toolName = 'Browser.saveWebPage';
        $agentConversationFileOrigin->accountId = 42;
        $agentConversationFileOrigin->agentSpaceId = 9;
        $agentConversationFileOrigin->agentBackgroundJobId = 33;
        $agentConversationFileOrigin->sourceUrl = 'https://www.example.org/about?session=abc';
        $fileChangeDrafts = new AIConversationFileChangeDrafts();
        $pageDraft = AIConversationFileChangeDraft::forChange(AIConversationFileChange::SOURCE_WEB, AIConversationFileChange::CHANGE_DOWNLOADED, 'downloads/example.org/page.html', AIConversationFileChange::MOUNT_KIND_OWN_DRIVE);
        $pageDraft->fileRole = 'pageText';
        $logoDraft = AIConversationFileChangeDraft::forChange(AIConversationFileChange::SOURCE_WEB, AIConversationFileChange::CHANGE_DOWNLOADED, 'downloads/example.org/logo.svg', AIConversationFileChange::MOUNT_KIND_OWN_DRIVE);
        $logoDraft->fileRole = 'logo';
        $logoDraft->sourceUrl = 'https://example.org/img/logo.svg';
        $fileChangeDrafts->add($pageDraft, $logoDraft);

        $recordedFileChanges = $fileChangesService->recordFileChangesOfOrigin($agentConversationFileOrigin, $fileChangeDrafts);

        self::assertSame(2, array_sum(array_map('count', $fileChangesService->insertStatements)), 'every file of the slice is written (a few rows each by itself, many in multi-row statements)');
        $rows = array_values($recordedFileChanges->getElements());
        self::assertCount(2, $rows);
        self::assertSame([812, 800, 4711, 'call_9', 'Browser.saveWebPage', 42, 9], [$rows[0]->aiConversationId, $rows[0]->rootConversationId, $rows[0]->aiConversationMessageId, $rows[0]->toolCallId, $rows[0]->toolName, $rows[0]->accountId, $rows[0]->agentSpaceId]);
        self::assertSame(33, $rows[0]->agentBackgroundJobId);
        self::assertSame('example.org/about', $rows[0]->sourceUrl, 'host and path, never the query');
        self::assertSame('example.org/img/logo.svg', $rows[1]->sourceUrl, 'a file\'s own address wins');
        self::assertSame(['pageText', 'logo'], [$rows[0]->fileRole, $rows[1]->fileRole]);
        self::assertSame(AIConversationFileChange::CHANGE_DOWNLOADED, $rows[1]->changeType);
    }

    public function testWithoutAConversationNothingIsRecorded(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $fileChangeDrafts = new AIConversationFileChangeDrafts();
        $fileChangeDraft = AIConversationFileChangeDraft::forChange(AIConversationFileChange::SOURCE_WEB, AIConversationFileChange::CHANGE_DOWNLOADED, 'a.png', AIConversationFileChange::MOUNT_KIND_OWN_DRIVE);
        $fileChangeDrafts->add($fileChangeDraft);

        self::assertSame(0, $fileChangesService->recordFileChangesOfOrigin(new AgentConversationFileOrigin(), $fileChangeDrafts)->count());
        self::assertSame([], $fileChangesService->insertStatements);
    }

    public function testTheDownloadColumnsAreWrittenOnlyWhenARowCarriesOne(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $plainFileChange = new AIConversationFileChange();
        $plainFileChange->path = 'notes.md';
        $downloadedFileChange = new AIConversationFileChange();
        $downloadedFileChange->path = 'logo.svg';
        $downloadedFileChange->fileRole = 'logo';

        self::assertSame([], $fileChangesService->findDownloadColumnsOfRowsForTest([$plainFileChange]));
        self::assertSame(['sourceUrl', 'agentBackgroundJobId', 'fileRole'], $fileChangesService->findDownloadColumnsOfRowsForTest([$plainFileChange, $downloadedFileChange]));
    }

    public function testBeforeTheDdlADownloadIsRecordedWithoutItsDownloadColumns(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $fileChangesService->fileChangeSchemaService = new FixtureFileChangeSchemaService(false);
        $downloadedFileChange = new AIConversationFileChange();
        $downloadedFileChange->path = 'logo.svg';
        $downloadedFileChange->fileRole = 'logo';
        $downloadedFileChange->sourceUrl = 'example.com/logo.svg';
        $downloadedFileChange->agentBackgroundJobId = 33;

        self::assertSame([], $fileChangesService->findDownloadColumnsOfRowsForTest([$downloadedFileChange]), 'the statement leaves out the columns the table does not have');
        self::assertFalse($fileChangesService->fileChangeSchemaService->areDownloadColumnsAvailable());
        self::assertSame(['sourceUrl', 'agentBackgroundJobId', 'fileRole'], $fileChangesService->fileChangeSchemaService->findMissingColumnsOfModel(DBAIConversationFileChangeModel::class), 'reads narrow their select by the same columns');
    }
}
