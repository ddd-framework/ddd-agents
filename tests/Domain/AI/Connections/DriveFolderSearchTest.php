<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The folder search of the root picker on the FAKE drive (the manager's own view of a connection: no roots apply):
 * only folders and shared drives whose name matches, shared drives first, paged through `nextPageToken`.
 */
class DriveFolderSearchTest extends UnitTestCase
{
    protected const string FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'folder-1', 'name' => 'Offers 2026', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'file-1', 'name' => 'Offers overview.pdf', 'mimeType' => 'application/pdf', 'parents' => ['folder-1'], 'headRevisionId' => '1'],
            ['id' => 'folder-2', 'name' => 'old offers', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['folder-1'], 'version' => '1'],
            ['id' => 'folder-3', 'name' => 'Offers (trashed)', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1', 'trashed' => true],
            ['id' => 'folder-4', 'name' => 'Marketing', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'drive-9', 'name' => 'Offers team drive', 'mimeType' => self::FOLDER_MIME_TYPE, 'driveId' => 'drive-9', 'version' => '1'],
            ['id' => 'folder-5', 'name' => 'Offers 2027', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['drive-9'], 'driveId' => 'drive-9', 'version' => '1'],
            ['id' => 'doc-1', 'name' => 'Offers plan', 'mimeType' => 'application/vnd.google-apps.document', 'parents' => ['folder-1'], 'version' => '1'],
        ]]]);
    }

    public function testOnlyFoldersAndSharedDrivesWhoseNameMatchComeBackSharedDrivesFirst(): void
    {
        $driveAdapter = $this->getDriveAdapter();
        $foundFolders = $driveAdapter->searchDriveFolders('OFFERS', null, 50);
        self::assertSame(['drive-9', 'folder-1', 'folder-2', 'folder-5'], static::itemIdsOf($foundFolders), 'no file, no native document, no trashed folder, any case');
        self::assertNull($foundFolders->nextPageToken);
        $sharedDrive = $foundFolders->first();
        self::assertSame($sharedDrive?->itemId, $sharedDrive?->driveId, 'a shared drive: itemId = driveId');
        foreach ($foundFolders->getElements() as $driveItem) {
            self::assertSame(AgentConnectionDriveItem::KIND_FOLDER, $driveItem->kind);
        }
        self::assertSame(['folder-4'], static::itemIdsOf($driveAdapter->searchDriveFolders('market', null, 50)));
        self::assertSame([], static::itemIdsOf($driveAdapter->searchDriveFolders('nothing like this', null, 50)));
    }

    public function testTheSharedDrivesOfTheFakeDriveAreListedByNameWithTheDrivesOwnCapabilities(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'folder-1', 'name' => 'Aaa folder', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'drive-2', 'name' => 'Marketing', 'mimeType' => self::FOLDER_MIME_TYPE, 'driveId' => 'drive-2', 'version' => '1', 'capabilities' => ['canEdit' => true, 'canShare' => true, 'canManageMembers' => true]],
            ['id' => 'drive-1', 'name' => 'buchhaltung', 'mimeType' => self::FOLDER_MIME_TYPE, 'driveId' => 'drive-1', 'version' => '1', 'capabilities' => ['canEdit' => true]],
            ['id' => 'folder-2', 'name' => 'In a drive', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['drive-2'], 'driveId' => 'drive-2', 'version' => '1'],
            ['id' => 'drive-3', 'name' => 'Partner', 'mimeType' => self::FOLDER_MIME_TYPE, 'driveId' => 'drive-3', 'version' => '1'],
        ]]]);
        $driveAdapter = $this->getDriveAdapter();
        $firstPage = $driveAdapter->listSharedDrives(null, 2);
        self::assertSame(['drive-1', 'drive-2'], static::itemIdsOf($firstPage), 'only the drives themselves, A to Z in any case');
        self::assertSame('2', $firstPage->nextPageToken);
        self::assertFalse($firstPage->getElements()[0]->canManageMembers);
        self::assertTrue($firstPage->getElements()[1]->canManageMembers);
        self::assertTrue($firstPage->getElements()[1]->canShare);
        self::assertSame(AgentConnectionDriveItem::KIND_FOLDER, $firstPage->getElements()[1]->kind);
        $secondPage = $driveAdapter->listSharedDrives($firstPage->nextPageToken, 2);
        self::assertSame(['drive-3'], static::itemIdsOf($secondPage));
        self::assertNull($secondPage->nextPageToken);
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => []]]);
        self::assertSame(0, $this->getDriveAdapter()->listSharedDrives(null, 50)->count(), 'no shared drive: an empty list');
    }

    public function testTheFolderSearchIsPagedThroughItsNextPageToken(): void
    {
        $driveAdapter = $this->getDriveAdapter();
        $collectedItemIds = [];
        $pageToken = null;
        $pages = 0;
        do {
            $pageOfFolders = $driveAdapter->searchDriveFolders('offers', $pageToken, 3);
            self::assertLessThanOrEqual(3, $pageOfFolders->count());
            $collectedItemIds = [...$collectedItemIds, ...static::itemIdsOf($pageOfFolders)];
            $pageToken = $pageOfFolders->nextPageToken;
            $pages++;
        } while ($pageToken !== null && $pages < 10);
        self::assertSame(2, $pages);
        self::assertSame(['drive-9', 'folder-1', 'folder-2', 'folder-5'], $collectedItemIds, 'every hit once');
    }

    protected function getDriveAdapter(): DriveAgentConnectionAdapter
    {
        return new FakeAgentConnectionAdapter();
    }

    /** @return string[] */
    protected static function itemIdsOf(AgentConnectionDriveItems $driveItems): array
    {
        $itemIds = [];
        foreach ($driveItems->getElements() as $driveItem) {
            $itemIds[] = $driveItem->itemId;
        }
        return $itemIds;
    }
}
