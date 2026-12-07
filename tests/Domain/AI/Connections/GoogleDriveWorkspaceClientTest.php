<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent;
use DDD\Domain\AI\Libs\Connections\Google\GoogleDriveWorkspaceClient;
use DDD\Tests\Agents\Support\Connections\SmallChunkGoogleDriveWorkspaceClient;
use DDD\Tests\Agents\Support\UnitTestCase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use stdClass;

/**
 * The Drive v3 calls of the file writes and searches, against a mocked Guzzle client and provider answers in the shape
 * of the Drive v3 reference (`files`, `drives`, the resumable upload protocol): method, URL, query, body and the
 * chunks of a resumable upload. Also: a file is never asked for a capability only a shared drive has.
 */
class GoogleDriveWorkspaceClientTest extends UnitTestCase
{
    protected const string SESSION_URL = 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=ADPycdv-session-1';

    /** A `files` resource as Drive v3 answers it for ITEM_FIELDS (a binary file in a shared drive) */
    protected const array FILE_JSON = [
        'id' => 'file-1', 'name' => 'Offer 2027.pdf', 'mimeType' => 'application/pdf', 'parents' => ['folder-1'],
        'size' => '614400', 'md5Checksum' => '9e107d9d372bb6826bd81d3542a419d6', 'headRevisionId' => '0B5rev-2', 'version' => '14',
        'modifiedTime' => '2026-11-28T10:15:30.000Z', 'webViewLink' => 'https://drive.google.com/file/d/file-1/view', 'driveId' => 'drive-9',
        'trashed' => false, 'capabilities' => ['canEdit' => true, 'canComment' => true, 'canShare' => false, 'canTrash' => true],
    ];

    protected const array FOLDER_JSON = [
        'id' => 'folder-2', 'name' => 'Offers', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['folder-1'], 'version' => '3',
        'modifiedTime' => '2026-11-28T10:15:30.000Z', 'webViewLink' => 'https://drive.google.com/drive/folders/folder-2',
        'trashed' => false, 'capabilities' => ['canEdit' => true, 'canComment' => true, 'canShare' => true, 'canTrash' => true],
    ];

    /** @var array<int, array{method: string, url: string, options: array<string, mixed>}> the requests sent, oldest first */
    protected array $sentRequests = [];

    /** @var Response[] the answers still to give, next first */
    protected array $queuedResponses = [];

    public function testAFileIsNeverAskedForACapabilityOfASharedDrive(): void
    {
        self::assertStringNotContainsString('canManageMembers', GoogleDriveWorkspaceClient::ITEM_FIELDS);
        $driveClient = $this->buildClient(
            static::jsonResponse(self::FILE_JSON),
            static::jsonResponse(['files' => [self::FILE_JSON]]),
            static::jsonResponse(['files' => [self::FILE_JSON]]),
            static::jsonResponse(['files' => [self::FILE_JSON]]),
        );
        $driveClient->getDriveItem('file-1');
        $driveClient->listFolderChildren('folder-1', null, 50);
        $driveClient->searchDriveItems('offer', null, 50);
        $driveClient->listSharedWithMe(null, 50);
        self::assertCount(4, $this->sentRequests);
        foreach ($this->sentRequests as $sentRequest) {
            self::assertStringNotContainsString('canManageMembers', (string)$sentRequest['options']['query']['fields'], $sentRequest['url']);
            self::assertStringContainsString('capabilities(canEdit,canComment,canShare,canTrash)', (string)$sentRequest['options']['query']['fields']);
        }
    }

    public function testTheTopFolderOfASharedDriveCarriesTheDrivesOwnName(): void
    {
        $sharedDriveRootJson = ['id' => '0ATeamDriveId', 'name' => 'Drive', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => '0ATeamDriveId', 'trashed' => false];
        $driveClient = $this->buildClient(static::jsonResponse($sharedDriveRootJson), static::jsonResponse(['name' => 'Marketing']));

        $driveItem = $driveClient->getDriveItem('0ATeamDriveId');

        self::assertSame('Marketing', $driveItem->name, 'files.get answers the generic "Drive" for a shared drive\'s top folder');
        self::assertCount(2, $this->sentRequests);
        self::assertSame('https://www.googleapis.com/drive/v3/drives/0ATeamDriveId', $this->sentRequests[1]['url']);
        self::assertSame(['fields' => 'name'], $this->sentRequests[1]['options']['query']);
    }

    public function testASharedDriveWhoseNameCannotBeReadKeepsTheGenericNameAndAFolderIsReadOnce(): void
    {
        $sharedDriveRootJson = ['id' => '0ATeamDriveId', 'name' => 'Drive', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => '0ATeamDriveId', 'trashed' => false];
        $driveClient = $this->buildClient(static::jsonResponse($sharedDriveRootJson), static::jsonResponse(['error' => ['message' => 'Insufficient permissions']], 403));
        self::assertSame(GoogleDriveWorkspaceClient::SHARED_DRIVE_ROOT_FILES_NAME, $driveClient->getDriveItem('0ATeamDriveId')->name);

        $folderClient = $this->buildClient(static::jsonResponse(self::FOLDER_JSON + ['driveId' => '0ATeamDriveId']));
        self::assertSame('Offers', $folderClient->getDriveItem('folder-2')->name);
        self::assertCount(1, $this->sentRequests, 'a folder inside a shared drive needs no drives.get');
    }

    public function testADriveItemOfAFileNeverManagesMembers(): void
    {
        $driveItem = GoogleDriveWorkspaceClient::toDriveItem(self::FILE_JSON);
        self::assertFalse($driveItem->canManageMembers);
        self::assertTrue($driveItem->canEdit);
        self::assertTrue($driveItem->canTrash);
        self::assertFalse($driveItem->canShare);
        self::assertSame('0B5rev-2', $driveItem->getRevisionKey());
        $withForeignCapability = self::FILE_JSON;
        $withForeignCapability['capabilities']['canManageMembers'] = true;
        self::assertFalse(GoogleDriveWorkspaceClient::toDriveItem($withForeignCapability)->canManageMembers, 'a file carries no such capability, whatever a payload says');
    }

    public function testEveryItemReadAsksWhoChangedItLastAndTheItemCarriesTheName(): void
    {
        $driveClient = $this->buildClient(
            static::jsonResponse(self::FILE_JSON + ['lastModifyingUser' => ['displayName' => ' Anna Owner ']]),
            static::jsonResponse(['files' => [self::FOLDER_JSON]]),
        );

        $driveItem = $driveClient->getDriveItem('file-1');
        $driveClient->listFolderChildren('folder-1', null, 50);

        self::assertSame('Anna Owner', $driveItem->modifiedByName);
        foreach ($this->sentRequests as $sentRequest) {
            self::assertStringContainsString('lastModifyingUser(displayName)', (string)$sentRequest['options']['query']['fields'], $sentRequest['url']);
        }
        self::assertNull(GoogleDriveWorkspaceClient::toDriveItem(self::FOLDER_JSON)->modifiedByName, 'no user in the answer: no name');
        self::assertNull(GoogleDriveWorkspaceClient::toDriveItem(self::FILE_JSON + ['lastModifyingUser' => ['displayName' => '']])->modifiedByName);
    }

    public function testANewFileIsUploadedInAResumableSessionInChunks(): void
    {
        $content = static::buildContent(614400);
        $driveClient = $this->buildClient(
            new Response(200, ['Location' => self::SESSION_URL]),
            new Response(308, ['Range' => 'bytes=0-262143']),
            new Response(308, ['Range' => 'bytes=0-524287']),
            static::jsonResponse(self::FILE_JSON),
        );
        $driveItem = $driveClient->uploadNewDriveFile('folder-1', 'Offer 2027.pdf', new AgentConnectionStepContent(Utils::streamFor($content), 614400, 'application/pdf'));

        self::assertSame('file-1', $driveItem->itemId);
        self::assertSame('0B5rev-2', $driveItem->getRevisionKey());
        self::assertCount(4, $this->sentRequests);

        $sessionRequest = $this->sentRequests[0];
        self::assertSame('POST', $sessionRequest['method']);
        self::assertSame('https://www.googleapis.com/upload/drive/v3/files', $sessionRequest['url']);
        self::assertSame(['uploadType' => 'resumable', 'supportsAllDrives' => 'true', 'fields' => GoogleDriveWorkspaceClient::ITEM_FIELDS], $sessionRequest['options']['query']);
        self::assertSame(['name' => 'Offer 2027.pdf', 'parents' => ['folder-1']], $sessionRequest['options']['json']);
        self::assertSame(['X-Upload-Content-Type' => 'application/pdf', 'X-Upload-Content-Length' => '614400'], $sessionRequest['options']['headers']);
        self::assertArrayNotHasKey('body', $sessionRequest['options'], 'the session is opened with the metadata only');

        $expectedRanges = ['bytes 0-262143/614400', 'bytes 262144-524287/614400', 'bytes 524288-614399/614400'];
        $sentContent = '';
        foreach ($expectedRanges as $chunkNumber => $expectedRange) {
            $chunkRequest = $this->sentRequests[$chunkNumber + 1];
            self::assertSame('PUT', $chunkRequest['method']);
            self::assertSame(self::SESSION_URL, $chunkRequest['url'], 'the session URL as the provider gave it');
            self::assertArrayNotHasKey('query', $chunkRequest['options'], 'a query option would replace the session id of the URL');
            self::assertSame($expectedRange, $chunkRequest['options']['headers']['Content-Range']);
            self::assertSame((string)strlen($chunkRequest['options']['body']), $chunkRequest['options']['headers']['Content-Length']);
            self::assertFalse($chunkRequest['options']['allow_redirects']);
            $sentContent .= $chunkRequest['options']['body'];
        }
        self::assertSame(SmallChunkGoogleDriveWorkspaceClient::CHUNK_BYTES, strlen($this->sentRequests[1]['options']['body']));
        self::assertSame(SmallChunkGoogleDriveWorkspaceClient::CHUNK_BYTES, strlen($this->sentRequests[2]['options']['body']));
        self::assertSame(90112, strlen($this->sentRequests[3]['options']['body']), 'only the last chunk is shorter');
        self::assertSame(sha1($content), sha1($sentContent), 'the chunks are the content, in order');
    }

    public function testTheChunkOfAnUploadIsAMultipleOf256KiBAndAStreamNeedsNoSeek(): void
    {
        $driveClient = $this->buildClient(new Response(200, ['Location' => self::SESSION_URL]), static::jsonResponse(self::FILE_JSON));
        self::assertSame(0, $driveClient->getDefaultResumableUploadChunkBytes() % 262144);
        self::assertGreaterThanOrEqual(262144, $driveClient->getDefaultResumableUploadChunkBytes());

        $content = static::buildContent(1000);
        $driveClient->uploadNewDriveFile('folder-1', 'Small.bin', new AgentConnectionStepContent(new NoSeekStream(Utils::streamFor($content)), 1000, ''));
        self::assertCount(2, $this->sentRequests);
        self::assertSame('application/octet-stream', $this->sentRequests[0]['options']['headers']['X-Upload-Content-Type'], 'no content type named');
        self::assertSame('bytes 0-999/1000', $this->sentRequests[1]['options']['headers']['Content-Range']);
        self::assertSame($content, $this->sentRequests[1]['options']['body']);
    }

    public function testAnUploadGoesOnWhereTheProviderHoldsFewerBytesThanWereSent(): void
    {
        $content = static::buildContent(400000);
        $driveClient = $this->buildClient(
            new Response(200, ['Location' => self::SESSION_URL]),
            new Response(308, ['Range' => 'bytes=0-131071']),
            new Response(308, ['Range' => 'bytes=0-393215']),
            static::jsonResponse(self::FILE_JSON),
        );
        $driveClient->uploadNewDriveFile('folder-1', 'Offer.pdf', new AgentConnectionStepContent(Utils::streamFor($content), 400000, 'application/pdf'));
        self::assertCount(4, $this->sentRequests);
        self::assertSame('bytes 0-262143/400000', $this->sentRequests[1]['options']['headers']['Content-Range']);
        self::assertSame('bytes 131072-393215/400000', $this->sentRequests[2]['options']['headers']['Content-Range'], 'from the first byte the provider does not hold');
        self::assertSame(substr($content, 131072, 262144), $this->sentRequests[2]['options']['body']);
        self::assertSame('bytes 393216-399999/400000', $this->sentRequests[3]['options']['headers']['Content-Range']);
        self::assertSame(substr($content, 393216), $this->sentRequests[3]['options']['body']);
    }

    public function testAnUploadThatCannotGoOnFails(): void
    {
        $content = static::buildContent(400000);
        // the provider holds fewer bytes and the stream cannot seek back
        $driveClient = $this->buildClient(new Response(200, ['Location' => self::SESSION_URL]), new Response(308, ['Range' => 'bytes=0-131071']));
        try {
            $driveClient->uploadNewDriveFile('folder-1', 'Offer.pdf', new AgentConnectionStepContent(new NoSeekStream(Utils::streamFor($content)), 400000, 'application/pdf'));
            self::fail('a stream that cannot seek cannot send bytes again');
        } catch (AgentConnectionProviderException $providerFailure) {
            self::assertStringContainsString('holds 131072 of the 262144 bytes sent', $providerFailure->getMessage());
        }
        // the provider answers the end before the last byte was sent
        $driveClient = $this->buildClient(new Response(200, ['Location' => self::SESSION_URL]), static::jsonResponse(self::FILE_JSON));
        try {
            $driveClient->uploadNewDriveFile('folder-1', 'Offer.pdf', new AgentConnectionStepContent(Utils::streamFor($content), 400000, 'application/pdf'));
            self::fail('an upload that ends early is no upload');
        } catch (AgentConnectionProviderException $providerFailure) {
            self::assertStringContainsString('ended the upload after 262144 of 400000 bytes', $providerFailure->getMessage());
        }
        // the content is shorter than the size it names
        $driveClient = $this->buildClient(new Response(200, ['Location' => self::SESSION_URL]));
        try {
            $driveClient->uploadNewDriveFile('folder-1', 'Offer.pdf', new AgentConnectionStepContent(Utils::streamFor('short'), 400000, 'application/pdf'));
            self::fail('content shorter than its size is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('ended after 5 of 400000 bytes', $refused->getMessage());
        }
        self::assertCount(1, $this->sentRequests, 'no chunk was sent');
    }

    public function testAnEmptyFileIsUploadedWithOneRequestWithoutBytes(): void
    {
        $driveClient = $this->buildClient(new Response(200, ['Location' => self::SESSION_URL]), static::jsonResponse(self::FILE_JSON));
        $driveClient->uploadNewDriveFile('folder-1', 'Empty.txt', new AgentConnectionStepContent(Utils::streamFor(''), 0, 'text/plain'));
        self::assertSame('0', $this->sentRequests[0]['options']['headers']['X-Upload-Content-Length']);
        self::assertSame('PUT', $this->sentRequests[1]['method']);
        self::assertSame('bytes */0', $this->sentRequests[1]['options']['headers']['Content-Range']);
        self::assertSame('', $this->sentRequests[1]['options']['body']);
    }

    public function testAnUploadSessionOutsideTheProvidersHostsIsNeverUsed(): void
    {
        foreach ([
            'another host' => ['Location' => 'https://uploads.example.org/upload/drive/v3/files?upload_id=x'],
            'a look-alike host' => ['Location' => 'https://evilgoogleapis.com/upload?upload_id=x'],
            'no TLS' => ['Location' => 'http://www.googleapis.com/upload/drive/v3/files?upload_id=x'],
            'no session at all' => [],
        ] as $case => $headers) {
            $driveClient = $this->buildClient(new Response(200, $headers));
            try {
                $driveClient->uploadNewDriveFile('folder-1', 'Offer.pdf', new AgentConnectionStepContent(Utils::streamFor('bytes'), 5, 'application/pdf'));
                self::fail($case . ': the token must not follow');
            } catch (AgentConnectionProviderException $providerFailure) {
                self::assertStringContainsString('opened no upload session', $providerFailure->getMessage(), $case);
            }
            self::assertCount(1, $this->sentRequests, $case . ': no byte was sent');
        }
    }

    public function testNewContentIsSentOnlyOnTheHeadRevisionThatWasRead(): void
    {
        $driveClient = $this->buildClient(
            static::jsonResponse(self::FILE_JSON),
            new Response(200, ['Location' => self::SESSION_URL]),
            static::jsonResponse(['headRevisionId' => '0B5rev-3'] + self::FILE_JSON),
        );
        $driveItem = $driveClient->replaceDriveFileContent('file-1', new AgentConnectionStepContent(Utils::streamFor('new bytes'), 9, 'application/pdf'), '0B5rev-2');
        self::assertSame('0B5rev-3', $driveItem->getRevisionKey());
        self::assertSame(['GET', 'PATCH', 'PUT'], array_column($this->sentRequests, 'method'));
        self::assertSame('https://www.googleapis.com/drive/v3/files/file-1', $this->sentRequests[0]['url'], 'the head revision is read again right before');
        $sessionRequest = $this->sentRequests[1];
        self::assertSame('https://www.googleapis.com/upload/drive/v3/files/file-1', $sessionRequest['url']);
        self::assertSame(['uploadType' => 'resumable', 'supportsAllDrives' => 'true', 'fields' => GoogleDriveWorkspaceClient::ITEM_FIELDS], $sessionRequest['options']['query']);
        self::assertEquals(new stdClass(), $sessionRequest['options']['json'], 'an empty file resource: the metadata stays');
        self::assertSame('bytes 0-8/9', $this->sentRequests[2]['options']['headers']['Content-Range']);
        self::assertSame('new bytes', $this->sentRequests[2]['options']['body']);
    }

    public function testAStaleHeadRevisionOrANativeDocumentSendsNoContent(): void
    {
        $driveClient = $this->buildClient(static::jsonResponse(self::FILE_JSON));
        try {
            $driveClient->replaceDriveFileContent('file-1', new AgentConnectionStepContent(Utils::streamFor('new bytes'), 9, 'application/pdf'), '0B5rev-1');
            self::fail('the file changed since it was read');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('changed since it was read (revision 0B5rev-1, now 0B5rev-2)', $refused->getMessage());
        }
        self::assertSame(['GET'], array_column($this->sentRequests, 'method'), 'no upload session was opened');

        $driveClient = $this->buildClient(static::jsonResponse(['id' => 'doc-1', 'name' => 'Plan', 'mimeType' => 'application/vnd.google-apps.document', 'version' => '9']));
        try {
            $driveClient->replaceDriveFileContent('doc-1', new AgentConnectionStepContent(Utils::streamFor('new bytes'), 9, 'text/plain'), '9');
            self::fail('a native document is edited, never overwritten');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('is no binary file', $refused->getMessage());
        }
        self::assertSame(['GET'], array_column($this->sentRequests, 'method'));
    }

    public function testAFolderAndANativeDocumentAreCreatedWithoutContent(): void
    {
        $driveClient = $this->buildClient(static::jsonResponse(self::FOLDER_JSON));
        $createdFolder = $driveClient->createDriveFolder('folder-1', 'Offers');
        self::assertTrue($createdFolder->isFolder());
        self::assertSame('folder-2', $createdFolder->itemId);
        $this->assertCreateRequest($this->sentRequests[0], 'Offers', 'application/vnd.google-apps.folder');

        foreach ([
            AgentConnectionDriveItem::KIND_GOOGLE_DOC => 'application/vnd.google-apps.document',
            AgentConnectionDriveItem::KIND_GOOGLE_SHEET => 'application/vnd.google-apps.spreadsheet',
            AgentConnectionDriveItem::KIND_GOOGLE_SLIDES => 'application/vnd.google-apps.presentation',
        ] as $kind => $mimeType) {
            $driveClient = $this->buildClient(static::jsonResponse(['id' => 'new-1', 'name' => 'New', 'mimeType' => $mimeType, 'parents' => ['folder-1'], 'version' => '1']));
            $createdDocument = $driveClient->createNativeDocument('folder-1', 'New', $kind);
            self::assertSame($kind, $createdDocument->kind);
            self::assertSame('1', $createdDocument->getRevisionKey());
            $this->assertCreateRequest($this->sentRequests[0], 'New', $mimeType);
        }
        foreach ([AgentConnectionDriveItem::KIND_FOLDER, AgentConnectionDriveItem::KIND_FILE, AgentConnectionDriveItem::KIND_GOOGLE_OTHER, 'application/pdf'] as $noDocumentKind) {
            $driveClient = $this->buildClient();
            try {
                $driveClient->createNativeDocument('folder-1', 'New', $noDocumentKind);
                self::fail($noDocumentKind . ' is no native document kind');
            } catch (AgentConnectionRefusedException $refused) {
                self::assertStringContainsString('No native document of the kind', $refused->getMessage());
            }
            self::assertSame([], $this->sentRequests);
        }
    }

    public function testAMoveAddsTheNewParentAndRemovesTheOthers(): void
    {
        $driveClient = $this->buildClient(static::jsonResponse(self::FILE_JSON), static::jsonResponse(['parents' => ['folder-7']] + self::FILE_JSON));
        $movedItem = $driveClient->moveDriveItem('file-1', 'folder-7');
        self::assertSame(['folder-7'], $movedItem->parentIds);
        self::assertSame(['GET', 'PATCH'], array_column($this->sentRequests, 'method'));
        $moveRequest = $this->sentRequests[1];
        self::assertSame('https://www.googleapis.com/drive/v3/files/file-1', $moveRequest['url']);
        self::assertSame(['addParents' => 'folder-7', 'supportsAllDrives' => 'true', 'fields' => GoogleDriveWorkspaceClient::ITEM_FIELDS, 'removeParents' => 'folder-1'], $moveRequest['options']['query']);
        self::assertEquals(new stdClass(), $moveRequest['options']['json'], 'an empty file resource as the body');

        $driveClient = $this->buildClient(static::jsonResponse(self::FILE_JSON));
        self::assertSame(['folder-1'], $driveClient->moveDriveItem('file-1', 'folder-1')->parentIds);
        self::assertSame(['GET'], array_column($this->sentRequests, 'method'), 'already there: nothing is written');

        $driveClient = $this->buildClient(static::jsonResponse(['parents' => []] + self::FILE_JSON), static::jsonResponse(['parents' => ['folder-7']] + self::FILE_JSON));
        $driveClient->moveDriveItem('file-1', 'folder-7');
        self::assertArrayNotHasKey('removeParents', $this->sentRequests[1]['options']['query']);
    }

    public function testARenameWritesOnlyTheName(): void
    {
        $driveClient = $this->buildClient(static::jsonResponse(['name' => 'Offer 2028.pdf'] + self::FILE_JSON));
        $renamedItem = $driveClient->renameDriveItem('file/1', 'Offer 2028.pdf');
        self::assertSame('Offer 2028.pdf', $renamedItem->name);
        $renameRequest = $this->sentRequests[0];
        self::assertSame('PATCH', $renameRequest['method']);
        self::assertSame('https://www.googleapis.com/drive/v3/files/file%2F1', $renameRequest['url'], 'the id is encoded into the path');
        self::assertSame(['supportsAllDrives' => 'true', 'fields' => GoogleDriveWorkspaceClient::ITEM_FIELDS], $renameRequest['options']['query']);
        self::assertSame(['name' => 'Offer 2028.pdf'], $renameRequest['options']['json']);
    }

    public function testASharedDriveIsSearchedAsItsOwnCorpus(): void
    {
        $driveClient = $this->buildClient(static::jsonResponse(['files' => [self::FILE_JSON], 'nextPageToken' => 'page-3']));
        $driveItems = $driveClient->searchDriveItemsInSharedDrive('drive-9', "o'brien", 'page-2', 100);
        self::assertSame('page-3', $driveItems->nextPageToken);
        self::assertSame('file-1', $driveItems->first()?->itemId);
        $searchRequest = $this->sentRequests[0];
        self::assertSame('GET', $searchRequest['method']);
        self::assertSame('https://www.googleapis.com/drive/v3/files', $searchRequest['url']);
        $query = $searchRequest['options']['query'];
        self::assertSame('drive', $query['corpora']);
        self::assertSame('drive-9', $query['driveId']);
        self::assertSame('true', $query['includeItemsFromAllDrives']);
        self::assertSame('true', $query['supportsAllDrives']);
        self::assertSame('page-2', $query['pageToken']);
        self::assertSame('100', $query['pageSize']);
        self::assertSame("trashed = false and (name contains 'o\\'brien' or fullText contains 'o\\'brien')", $query['q']);
    }

    /** The provider answers 403 "Sorting is not supported for queries with fullText terms" to a sorted full-text search. */
    public function testAFullTextSearchAsksForNoSortOrderAndAFolderListingKeepsIts(): void
    {
        $driveClient = $this->buildClient(
            static::jsonResponse(['files' => [self::FILE_JSON]]),
            static::jsonResponse(['files' => [self::FILE_JSON]]),
            static::jsonResponse(['files' => [self::FILE_JSON]])
        );
        $driveClient->searchDriveItems('offer', null, 50);
        $driveClient->searchDriveItemsInSharedDrive('drive-9', 'offer', null, 50);
        $driveClient->listFolderChildren('folder-1', null, 50);
        self::assertArrayNotHasKey('orderBy', $this->sentRequests[0]['options']['query']);
        self::assertArrayNotHasKey('orderBy', $this->sentRequests[1]['options']['query']);
        self::assertSame('folder,name', $this->sentRequests[2]['options']['query']['orderBy']);
    }

    /** The whole My Drive as a root: the user's corpus without the items of any shared drive */
    public function testTheSearchOfMyDriveAsksTheUsersCorpusWithoutSharedDrives(): void
    {
        $myDriveFileJson = ['id' => 'file-2', 'name' => 'Offer.txt', 'mimeType' => 'text/plain', 'parents' => ['0AMyDriveId'], 'ownedByMe' => true, 'trashed' => false];
        $driveClient = $this->buildClient(
            static::jsonResponse(['files' => [$myDriveFileJson], 'nextPageToken' => 'page-2']),
            static::jsonResponse(['files' => [$myDriveFileJson]])
        );
        $pageItems = $driveClient->searchDriveItemsInMyDrive('offer', null, 100);
        self::assertSame('page-2', $pageItems->nextPageToken);
        $query = $this->sentRequests[0]['options']['query'];
        self::assertSame('user', $query['corpora']);
        self::assertSame('false', $query['includeItemsFromAllDrives']);
        self::assertSame('true', $query['supportsAllDrives']);
        self::assertArrayNotHasKey('driveId', $query);
        self::assertSame("trashed = false and (name contains 'offer' or fullText contains 'offer')", $query['q']);

        $driveClient->searchDriveItemsInMyDrive('', 'page-2', 100, new \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters(modifiedFrom: '2026-11-01'));
        $query = $this->sentRequests[1]['options']['query'];
        self::assertSame('user', $query['corpora']);
        self::assertSame('page-2', $query['pageToken']);
        self::assertStringStartsWith('trashed = false and modifiedTime >= ', $query['q']);
    }

    public function testTheFolderSearchOfThePickerAsksAllDrivesAndListsMatchingSharedDrivesFirst(): void
    {
        $driveClient = $this->buildClient(
            static::jsonResponse(['drives' => [
                ['id' => 'drive-9', 'name' => 'Offers 2027', 'capabilities' => ['canEdit' => true, 'canComment' => true, 'canShare' => true, 'canManageMembers' => true]],
                ['id' => 'drive-8', 'name' => 'Marketing', 'capabilities' => ['canEdit' => true]],
                ['id' => 'drive-7', 'name' => 'old OFFERS', 'capabilities' => ['canEdit' => false, 'canManageMembers' => false]],
            ]]),
            static::jsonResponse(['files' => [self::FOLDER_JSON, ['id' => 'drive-9', 'name' => 'Offers 2027', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => 'drive-9']], 'nextPageToken' => 'folders-2']),
        );
        $driveItems = $driveClient->searchDriveFolders("offers", null, 25);

        self::assertSame(['drive-9', 'drive-7', 'folder-2'], array_map(static fn (AgentConnectionDriveItem $driveItem): string => $driveItem->itemId, $driveItems->getElements()), 'the drives whose name matches, then the folders; a drive is listed once');
        self::assertSame('folders-2', $driveItems->nextPageToken);
        $sharedDrive = $driveItems->first();
        self::assertSame('drive-9', $sharedDrive?->driveId, 'a shared drive: itemId = driveId');
        self::assertSame(AgentConnectionDriveItem::KIND_FOLDER, $sharedDrive->kind);
        self::assertSame('Offers 2027', $sharedDrive->name);
        self::assertTrue($sharedDrive->canManageMembers, 'the capability of the drive itself, read from the drives resource');
        self::assertTrue($sharedDrive->canShare);

        self::assertSame(['GET', 'GET'], array_column($this->sentRequests, 'method'));
        self::assertSame('https://www.googleapis.com/drive/v3/drives', $this->sentRequests[0]['url']);
        self::assertSame(['pageSize' => '100', 'fields' => 'nextPageToken,drives(id,name,capabilities(canEdit,canComment,canShare,canManageMembers))'], $this->sentRequests[0]['options']['query']);
        self::assertSame('https://www.googleapis.com/drive/v3/files', $this->sentRequests[1]['url']);
        self::assertSame([
            'q' => "mimeType = 'application/vnd.google-apps.folder' and name contains 'offers' and trashed = false",
            'corpora' => 'allDrives', 'includeItemsFromAllDrives' => 'true', 'supportsAllDrives' => 'true',
            'pageSize' => '25',
            'fields' => 'nextPageToken,files(' . GoogleDriveWorkspaceClient::ITEM_FIELDS . ')',
        ], $this->sentRequests[1]['options']['query']);
    }

    public function testTheSharedDrivesAreListedByNameWithTheirOwnCapabilitiesAndPagedByOffset(): void
    {
        $drivesJson = ['drives' => [
            ['id' => 'drive-3', 'name' => 'vertrieb', 'capabilities' => ['canEdit' => true, 'canShare' => false, 'canManageMembers' => false]],
            ['id' => 'drive-1', 'name' => 'Marketing', 'capabilities' => ['canEdit' => true, 'canComment' => true, 'canShare' => true, 'canManageMembers' => true]],
            ['id' => 'drive-2', 'name' => 'Buchhaltung', 'capabilities' => ['canEdit' => false]],
        ]];
        $driveClient = $this->buildClient(static::jsonResponse($drivesJson), static::jsonResponse($drivesJson));
        $firstPage = $driveClient->listSharedDrives(null, 2);
        self::assertSame(['drive-2', 'drive-1'], array_map(static fn (AgentConnectionDriveItem $driveItem): string => $driveItem->itemId, $firstPage->getElements()), 'A to Z, any case');
        self::assertSame('2', $firstPage->nextPageToken);
        $marketing = $firstPage->getElements()[1];
        self::assertSame('drive-1', $marketing->driveId, 'a shared drive: itemId = driveId');
        self::assertSame(AgentConnectionDriveItem::KIND_FOLDER, $marketing->kind);
        self::assertTrue($marketing->canManageMembers, 'the capability of the drive itself');
        self::assertTrue($marketing->canShare);
        self::assertFalse($firstPage->getElements()[0]->canManageMembers);
        self::assertSame('https://www.googleapis.com/drive/v3/drives', $this->sentRequests[0]['url']);
        self::assertSame(['pageSize' => '100', 'fields' => 'nextPageToken,drives(id,name,capabilities(canEdit,canComment,canShare,canManageMembers))'], $this->sentRequests[0]['options']['query']);
        $secondPage = $driveClient->listSharedDrives('2', 2);
        self::assertSame(['drive-3'], array_map(static fn (AgentConnectionDriveItem $driveItem): string => $driveItem->itemId, $secondPage->getElements()));
        self::assertNull($secondPage->nextPageToken, 'the last page');
    }

    public function testAnAccountWithoutSharedDrivesAnswersAnEmptyListAndAPageIsAtMostAHundred(): void
    {
        $driveClient = $this->buildClient(static::jsonResponse([]));
        $sharedDrives = $driveClient->listSharedDrives(null, 50);
        self::assertSame(0, $sharedDrives->count());
        self::assertNull($sharedDrives->nextPageToken);
        $manyDrives = [];
        for ($driveNumber = 1; $driveNumber <= 120; $driveNumber++) {
            $manyDrive = AgentConnectionDriveItem::newInstance();
            $manyDrive->itemId = 'drive-' . $driveNumber;
            $manyDrive->name = sprintf('Drive %03d', $driveNumber);
            $manyDrives[] = $manyDrive;
        }
        $cappedPage = GoogleDriveWorkspaceClient::pageOfSharedDrives($manyDrives, null, 1000);
        self::assertSame(100, $cappedPage->count());
        self::assertSame('100', $cappedPage->nextPageToken);
    }

    public function testALaterPageOfTheFolderSearchContinuesTheFoldersOnly(): void
    {
        $driveClient = $this->buildClient(static::jsonResponse(['files' => [self::FOLDER_JSON]]));
        $driveItems = $driveClient->searchDriveFolders("o'brien", 'folders-2', 25);
        self::assertSame(['folder-2'], array_map(static fn (AgentConnectionDriveItem $driveItem): string => $driveItem->itemId, $driveItems->getElements()));
        self::assertNull($driveItems->nextPageToken, 'the last page');
        self::assertCount(1, $this->sentRequests, 'the shared drives came with the first page');
        self::assertSame('https://www.googleapis.com/drive/v3/files', $this->sentRequests[0]['url']);
        self::assertSame('folders-2', $this->sentRequests[0]['options']['query']['pageToken']);
        self::assertSame("mimeType = 'application/vnd.google-apps.folder' and name contains 'o\\'brien' and trashed = false", $this->sentRequests[0]['options']['query']['q']);
    }

    public function testTheSharedDrivesOfTheFolderSearchArePagedToTheirEnd(): void
    {
        $driveClient = $this->buildClient(
            static::jsonResponse(['drives' => [['id' => 'drive-1', 'name' => 'Team one']], 'nextPageToken' => 'drives-2']),
            static::jsonResponse(['drives' => [['id' => 'drive-2', 'name' => 'Team two']]]),
            static::jsonResponse(['files' => []]),
        );
        $driveItems = $driveClient->searchDriveFolders('team', null, 25);
        self::assertSame(2, $driveItems->count());
        self::assertSame('drives-2', $this->sentRequests[1]['options']['query']['pageToken']);
        self::assertNull($driveItems->nextPageToken);
    }

    public function testARefusalAndAFailureOfTheProviderKeepTheirKind(): void
    {
        $driveClient = $this->buildClient(static::jsonResponse(['error' => ['code' => 403, 'message' => 'The user does not have sufficient permissions for this file.']], 403));
        try {
            $driveClient->uploadNewDriveFile('folder-1', 'Offer.pdf', new AgentConnectionStepContent(Utils::streamFor('bytes'), 5, 'application/pdf'));
            self::fail('a 403 is a refusal');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('refused (403): The user does not have sufficient permissions', $refused->getMessage());
        }
        $driveClient = $this->buildClient(new Response(200, ['Location' => self::SESSION_URL]), static::jsonResponse(['error' => ['code' => 503, 'message' => 'Backend Error']], 503));
        $this->expectException(AgentConnectionProviderException::class);
        $this->expectExceptionMessage('failed (503): Backend Error');
        $driveClient->uploadNewDriveFile('folder-1', 'Offer.pdf', new AgentConnectionStepContent(Utils::streamFor('bytes'), 5, 'application/pdf'));
    }

    /** @param array{method: string, url: string, options: array<string, mixed>} $sentRequest */
    protected function assertCreateRequest(array $sentRequest, string $name, string $mimeType): void
    {
        self::assertSame('POST', $sentRequest['method']);
        self::assertSame('https://www.googleapis.com/drive/v3/files', $sentRequest['url']);
        self::assertSame(['supportsAllDrives' => 'true', 'fields' => GoogleDriveWorkspaceClient::ITEM_FIELDS], $sentRequest['options']['query']);
        self::assertSame(['name' => $name, 'mimeType' => $mimeType, 'parents' => ['folder-1']], $sentRequest['options']['json']);
        self::assertArrayNotHasKey('body', $sentRequest['options'], 'no content');
    }

    /** A client over a mocked Guzzle client that records every request and answers with `$responses` in order */
    protected function buildClient(Response ...$responses): SmallChunkGoogleDriveWorkspaceClient
    {
        $this->sentRequests = [];
        $this->queuedResponses = $responses;
        $httpClient = $this->createMock(ClientInterface::class);
        $httpClient->method('request')->willReturnCallback(function (string $method, $url, array $options = []): Response {
            $this->sentRequests[] = ['method' => $method, 'url' => (string)$url, 'options' => $options];
            $response = array_shift($this->queuedResponses);
            self::assertNotNull($response, 'a request more than the test expects: ' . $method . ' ' . $url);
            return $response;
        });
        return new SmallChunkGoogleDriveWorkspaceClient($httpClient);
    }

    /** @param array<string, mixed> $payload */
    protected static function jsonResponse(array $payload, int $statusCode = 200): Response
    {
        return new Response($statusCode, ['Content-Type' => 'application/json; charset=UTF-8'], (string)json_encode($payload));
    }

    /** Bytes that differ along the content, so a chunk sent at the wrong place is seen */
    protected static function buildContent(int $sizeBytes): string
    {
        $content = '';
        for ($blockNumber = 0; strlen($content) < $sizeBytes; $blockNumber++) {
            $content .= sha1((string)$blockNumber, true);
        }
        return substr($content, 0, $sizeBytes);
    }
}
