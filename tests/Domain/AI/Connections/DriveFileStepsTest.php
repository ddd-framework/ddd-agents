<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Listeners\Connections\AgentConnectionDriveItemWrittenListener;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDriveStepsService;
use DDD\Tests\Agents\Support\Connections\InMemoryStepContentSource;
use DDD\Tests\Agents\Support\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The file steps of a drive connection (new folder, upload, new content, new native document, move, rename, trash):
 * the item AND the target folder are checked against the roots right before the write, a released root itself is
 * never moved or trashed, an upload takes its bytes from a content source by reference, and a content replacement is
 * locked on the revision that was read.
 */
class DriveFileStepsTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 1;

    protected InMemoryAgentConnectionDriveStepsService $stepsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'root-a', 'name' => 'Team A', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'sub-a', 'name' => 'Sub', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root-a'], 'version' => '1'],
            ['id' => 'file-a', 'name' => 'Notes.txt', 'mimeType' => 'text/plain', 'parents' => ['sub-a'], 'headRevisionId' => '3', 'content' => 'old'],
            ['id' => 'doc-a', 'name' => 'Plan', 'mimeType' => 'application/vnd.google-apps.document', 'parents' => ['root-a'], 'version' => '7'],
            ['id' => 'root-b', 'name' => 'Team B', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'outside', 'name' => 'Private', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'secret', 'name' => 'Secret.txt', 'mimeType' => 'text/plain', 'parents' => ['outside'], 'headRevisionId' => '1', 'content' => 'x'],
        ]]]);
        $this->stepsService = new InMemoryAgentConnectionDriveStepsService();
        $this->stepsService->stepContentSource->contentByReference = ['testBlob/1' => 'new bytes', 'testBlob/blocked' => 'never sent'];
        $this->stepsService->stepContentSource->blockedReferences = ['testBlob/blocked'];
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 41;
        $this->agentConnection->displayName = 'Team drive';
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $this->agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $this->agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(AgentConnectionScopeBoundary::of('FOLDER', 'root-a'), AgentConnectionScopeBoundary::of('FOLDER', 'root-b'));
    }

    public function testTheNewStepsAreDriveStepsWithTheirOperation(): void
    {
        foreach ([AgentConnectionDriveStepsService::STEP_CREATE_FOLDER, AgentConnectionDriveStepsService::STEP_UPLOAD, AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT] as $stepKind) {
            self::assertSame(AgentConnectionAction::OPERATION_CREATE, AgentConnectionDriveStepsService::operationOfStep($stepKind), $stepKind);
        }
        foreach ([AgentConnectionDriveStepsService::STEP_REPLACE_CONTENT, AgentConnectionDriveStepsService::STEP_MOVE, AgentConnectionDriveStepsService::STEP_RENAME] as $stepKind) {
            self::assertSame(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::operationOfStep($stepKind), $stepKind);
        }
        self::assertSame(AgentConnectionAction::OPERATION_DELETE, AgentConnectionDriveStepsService::operationOfStep(AgentConnectionDriveStepsService::STEP_TRASH));
        self::assertNull(AgentConnectionDriveStepsService::operationOfStep(AgentConnectionDriveStepsService::STEP_EDIT_DOC), 'the document steps keep the operation their tool names');
        foreach (array_keys(AgentConnectionDriveStepsService::OPERATION_BY_STEP) as $stepKind) {
            self::assertTrue(AgentConnectionDriveStepsService::isDriveStep($this->buildStep($stepKind)), $stepKind);
            self::assertSame(
                AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
                AgentConnectionPermission::levelNeededFor((string)AgentConnectionDriveStepsService::operationOfStep($stepKind), false),
                $stepKind . ' needs the write level'
            );
        }
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, AgentConnectionPermission::levelNeededFor(AgentConnectionAction::OPERATION_DELETE, false));
    }

    public function testAFolderIsCreatedInsideTheRootsAndARootIsAValidTarget(): void
    {
        $sendResult = $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_CREATE_FOLDER, parentFolderId: 'sub-a', fileName: ' Drafts '));
        self::assertSame('fake-new-1', $sendResult->externalId);
        self::assertSame('1', $sendResult->revisionId);
        $createdFolder = $this->getItem('fake-new-1');
        self::assertSame('Drafts', $createdFolder->name);
        self::assertSame(['sub-a'], $createdFolder->parentIds);
        self::assertTrue($createdFolder->isFolder());

        $inRoot = $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_CREATE_FOLDER, parentFolderId: 'root-b', fileName: 'In the root'));
        self::assertSame('fake-new-2', $inRoot->externalId, 'new ids are deterministic');
        self::assertSame(['root-b'], $this->getItem('fake-new-2')->parentIds);
    }

    public function testAnUploadSendsTheBytesOfItsReferenceAndClosesTheStream(): void
    {
        $sendResult = $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_UPLOAD, parentFolderId: 'sub-a', fileName: 'Upload.txt', contentReference: 'testBlob/1'));
        $uploadedFile = $this->getItem($sendResult->externalId);
        self::assertSame('Upload.txt', $uploadedFile->name);
        self::assertSame(['sub-a'], $uploadedFile->parentIds);
        self::assertSame(9, $uploadedFile->sizeBytes);
        self::assertSame($uploadedFile->getRevisionKey(), $sendResult->revisionId);
        self::assertSame('new bytes', (new FakeAgentConnectionAdapter())->downloadDriveItem($sendResult->externalId, null, 1000)->content);
        $stepContentSource = $this->stepsService->stepContentSource;
        self::assertSame(['testBlob/1'], $stepContentSource->openedReferences);
        self::assertFalse($stepContentSource->openedStreams[0]->isReadable(), 'the step closes the stream it was given');
        $recordedPayload = json_encode(FakeAgentConnectionAdapter::$recordedSteps?->toObject(false));
        self::assertStringNotContainsString('new bytes', (string)$recordedPayload, 'a recorded step never holds bytes');
    }

    public function testAnUploadWithoutUsableContentIsRefused(): void
    {
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_UPLOAD, parentFolderId: 'sub-a', fileName: 'Upload.txt'), 'needs the content it sends');
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_UPLOAD, parentFolderId: 'sub-a', fileName: 'Upload.txt', contentReference: 'unknown/7'), 'No content source knows');
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_UPLOAD, parentFolderId: 'sub-a', fileName: 'Upload.txt', contentReference: 'testBlob/blocked'), 'is not released');
        $this->stepsService->setStepContentSources([]);
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_UPLOAD, parentFolderId: 'sub-a', fileName: 'Upload.txt', contentReference: 'testBlob/1'), 'No content source knows');
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps());
    }

    public function testNewContentIsLockedOnTheRevisionThatWasRead(): void
    {
        $replaceStep = $this->buildStep(AgentConnectionDriveStepsService::STEP_REPLACE_CONTENT, itemId: 'file-a', contentReference: 'testBlob/1', requiredRevisionId: '3');
        $sendResult = $this->stepsService->executeStep($replaceStep);
        self::assertSame('file-a', $sendResult->externalId);
        self::assertSame('4', $sendResult->revisionId, 'the new head revision');
        self::assertSame('new bytes', (new FakeAgentConnectionAdapter())->downloadDriveItem('file-a', null, 1000)->content);

        // the same step again: the head revision moved on since the read
        $this->assertStepRefused($replaceStep, 'changed since revision 3 (now 4)');
        self::assertSame(1, FakeAgentConnectionAdapter::countRecordedSteps(), 'the stale write changed nothing');
        self::assertFalse($this->stepsService->stepContentSource->openedStreams[1]->isReadable(), 'a refused write closes its stream too');
    }

    public function testNewContentNeedsARevisionABinaryFileAndAnItemInsideTheRoots(): void
    {
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_REPLACE_CONTENT, itemId: 'file-a', contentReference: 'testBlob/1'), 'needs the revision');
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_REPLACE_CONTENT, itemId: 'secret', contentReference: 'testBlob/1', requiredRevisionId: '1'), 'lies outside the folders released');
        self::assertSame('x', (new FakeAgentConnectionAdapter())->downloadDriveItem('secret', null, 1000)->content);
        self::assertSame([], $this->stepsService->stepContentSource->openedReferences, 'the roots are checked before any content is opened');
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_REPLACE_CONTENT, itemId: 'doc-a', contentReference: 'testBlob/1', requiredRevisionId: '7'), 'is no binary file');
    }

    public function testANativeDocumentOfEachKindIsCreated(): void
    {
        $kinds = [
            AgentConnectionDriveItem::KIND_GOOGLE_DOC => 'application/vnd.google-apps.document',
            AgentConnectionDriveItem::KIND_GOOGLE_SHEET => 'application/vnd.google-apps.spreadsheet',
            AgentConnectionDriveItem::KIND_GOOGLE_SLIDES => 'application/vnd.google-apps.presentation',
        ];
        foreach ($kinds as $documentKind => $mimeType) {
            $sendResult = $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT, parentFolderId: 'root-a', fileName: 'New ' . $documentKind, documentKind: $documentKind));
            $createdDocument = $this->getItem($sendResult->externalId);
            self::assertSame($mimeType, $createdDocument->mimeType);
            self::assertSame($documentKind, $createdDocument->kind);
            self::assertSame(['root-a'], $createdDocument->parentIds);
        }
        self::assertSame('1', (new FakeAgentConnectionAdapter())->readGoogleDoc('fake-new-1', 1000)->revisionId, 'the new document can be read (and edited) right away');
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT, parentFolderId: 'root-a', fileName: 'Form', documentKind: AgentConnectionDriveItem::KIND_GOOGLE_OTHER), 'No native document of the kind');
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT, parentFolderId: 'root-a', fileName: 'Folder', documentKind: AgentConnectionDriveItem::KIND_FOLDER), 'No native document of the kind');
    }

    public function testAnItemMovesOnlyBetweenFoldersInsideTheRoots(): void
    {
        $sendResult = $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_MOVE, itemId: 'file-a', parentFolderId: 'root-b'));
        self::assertSame('file-a', $sendResult->externalId);
        self::assertSame(['root-b'], $this->getItem('file-a')->parentIds);

        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_MOVE, itemId: 'file-a', parentFolderId: 'outside'), 'The item outside lies outside the folders released');
        self::assertSame(['root-b'], $this->getItem('file-a')->parentIds, 'a move out of the roots did not happen');
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_MOVE, itemId: 'secret', parentFolderId: 'root-a'), 'The item secret lies outside the folders released');
        self::assertSame(['outside'], $this->getItem('secret')->parentIds, 'an item outside the roots is never pulled in');
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_MOVE, itemId: 'file-a', parentFolderId: 'doc-a'), 'is no folder');
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_MOVE, itemId: 'file-a'), 'needs the folder it writes into');
    }

    public function testAReleasedRootIsNeitherMovedNorTrashed(): void
    {
        $moveOfRoot = $this->buildStep(AgentConnectionDriveStepsService::STEP_MOVE, itemId: 'root-a', parentFolderId: 'root-b');
        $this->assertStepRefused($moveOfRoot, AgentConnectionDriveStepsService::ROOT_NOT_MOVED_OR_TRASHED);
        self::assertSame(['my-drive'], $this->getItem('root-a')->parentIds);
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_TRASH, itemId: 'root-a'), AgentConnectionDriveStepsService::ROOT_NOT_MOVED_OR_TRASHED);
        self::assertFalse($this->getItem('root-a')->isTrashed);

        // what lies below a root is moved and trashed as before
        $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_MOVE, itemId: 'sub-a', parentFolderId: 'root-b'));
        self::assertSame(['root-b'], $this->getItem('sub-a')->parentIds);
        $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_TRASH, itemId: 'doc-a'));
        self::assertTrue($this->getItem('doc-a')->isTrashed);
        // a root may be renamed: it stays where it is
        $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_RENAME, itemId: 'root-a', fileName: 'Team A (new)'));
        self::assertSame('Team A (new)', $this->getItem('root-a')->name);
    }

    public function testAnItemIsRenamedOnlyInsideTheRoots(): void
    {
        $sendResult = $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_RENAME, itemId: 'file-a', fileName: 'Renamed.txt'));
        self::assertSame('file-a', $sendResult->externalId);
        self::assertSame('3', $sendResult->revisionId, 'a rename leaves the content revision');
        self::assertSame('Renamed.txt', $this->getItem('file-a')->name);
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_RENAME, itemId: 'secret', fileName: 'Mine.txt'), 'lies outside the folders released');
        self::assertSame('Secret.txt', $this->getItem('secret')->name);
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_RENAME, itemId: 'file-a', fileName: '   '), 'needs a name');
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_RENAME, itemId: 'file-a', fileName: str_repeat('n', 256)), 'needs a name');
    }

    public function testARenameMoveAndTrashTellTheListenersWhatTheProviderAnswered(): void
    {
        $recordingListener = new class () implements AgentConnectionDriveItemWrittenListener {
            /** @var string[] stepKind:itemId:name:parent of each call */
            public array $toldWrites = [];

            public function onDriveItemWritten(AgentConnectionOperation $agentConnectionOperation, string $stepKind, string $providerItemId, ?AgentConnectionDriveItem $writtenItem): void
            {
                $this->toldWrites[] = $stepKind . ':' . $providerItemId . ':' . ($writtenItem?->name ?? '-') . ':' . ($writtenItem?->parentIds[0] ?? '-');
            }
        };
        $this->stepsService->setDriveItemWrittenListeners([$recordingListener]);

        $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_RENAME, itemId: 'file-a', fileName: 'Renamed.txt'));
        $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_MOVE, itemId: 'file-a', parentFolderId: 'root-b'));
        $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_TRASH, itemId: 'doc-a'));
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_RENAME, itemId: 'secret', fileName: 'Mine.txt'), 'lies outside the folders released');
        $this->stepsService->executeStep($this->buildStep(AgentConnectionDriveStepsService::STEP_CREATE_FOLDER, parentFolderId: 'sub-a', fileName: 'Drafts'));

        self::assertSame(
            ['RENAME:file-a:Renamed.txt:sub-a', 'MOVE:file-a:Renamed.txt:root-b', 'TRASH:doc-a:-:-'],
            $recordingListener->toldWrites,
            'told after each accepted rename, move and trash with the provider\'s answer; a refused step and a create are not told'
        );
    }

    /** @return array<string, array{string, string|null}> */
    public static function provideStepsCreatingInAFolder(): array
    {
        return [
            'a new folder' => [AgentConnectionDriveStepsService::STEP_CREATE_FOLDER, null],
            'an upload' => [AgentConnectionDriveStepsService::STEP_UPLOAD, null],
            'a new native document' => [AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT, AgentConnectionDriveItem::KIND_GOOGLE_DOC],
        ];
    }

    #[DataProvider('provideStepsCreatingInAFolder')]
    public function testNothingIsCreatedOutsideTheRootsOrWithoutAFolder(string $stepKind, ?string $documentKind): void
    {
        $this->assertStepRefused($this->buildStep($stepKind, parentFolderId: 'outside', fileName: 'New', contentReference: 'testBlob/1', documentKind: $documentKind), 'The item outside lies outside the folders released');
        $this->assertStepRefused($this->buildStep($stepKind, fileName: 'New', contentReference: 'testBlob/1', documentKind: $documentKind), 'needs the folder it writes into');
        $this->assertStepRefused($this->buildStep($stepKind, parentFolderId: 'file-a', fileName: 'New', contentReference: 'testBlob/1', documentKind: $documentKind), 'is no folder');
        $this->assertStepRefused($this->buildStep($stepKind, parentFolderId: 'sub-a', fileName: '', contentReference: 'testBlob/1', documentKind: $documentKind), 'needs a name');
        // a create that names an item as well: the item is checked too
        $this->assertStepRefused($this->buildStep($stepKind, itemId: 'secret', parentFolderId: 'sub-a', fileName: 'New', contentReference: 'testBlob/1', documentKind: $documentKind), 'The item secret lies outside the folders released');
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps());
        self::assertSame([], $this->stepsService->stepContentSource->openedReferences);
    }

    public function testAFileStepUnderAnotherOperationIsRefused(): void
    {
        // a trash built as an update would be asked for the write level only
        $trashAsUpdate = $this->buildStep(AgentConnectionDriveStepsService::STEP_TRASH, itemId: 'file-a');
        $trashAsUpdate->operation = AgentConnectionAction::OPERATION_UPDATE;
        $this->assertStepRefused($trashAsUpdate, 'runs as DELETE, not as UPDATE');
        $renameAsRead = $this->buildStep(AgentConnectionDriveStepsService::STEP_RENAME, itemId: 'file-a', fileName: 'Renamed.txt');
        $renameAsRead->operation = AgentConnectionAction::OPERATION_READ;
        $this->assertStepRefused($renameAsRead, 'runs as UPDATE, not as READ');
        self::assertFalse($this->getItem('file-a')->isTrashed);
    }

    public function testWithoutAccessOrRootsNoFileStepRuns(): void
    {
        $step = $this->buildStep(AgentConnectionDriveStepsService::STEP_CREATE_FOLDER, parentFolderId: 'sub-a', fileName: 'Drafts');
        $step->actingAccountId = 99;
        $this->assertStepRefused($step, 'is no longer released for this account');
        $this->agentConnection->scopeBoundaries = new AgentConnectionScopeBoundaries();
        $this->assertStepRefused($this->buildStep(AgentConnectionDriveStepsService::STEP_CREATE_FOLDER, parentFolderId: 'sub-a', fileName: 'Drafts'), 'No folder of');
    }

    public function testTheContentSourceOfTheTestsAnswersOnlyItsOwnReferences(): void
    {
        $stepContentSource = new InMemoryStepContentSource();
        self::assertTrue($stepContentSource->supportsStepContentReference('testBlob/1'));
        self::assertFalse($stepContentSource->supportsStepContentReference('driveBlob/1'));
    }

    protected function assertStepRefused(AgentConnectionOperation $agentConnectionOperation, string $expectedReasonPart): void
    {
        $recordedStepsBefore = FakeAgentConnectionAdapter::countRecordedSteps();
        try {
            $this->stepsService->executeStep($agentConnectionOperation);
            self::fail('The step ' . $agentConnectionOperation->stepArguments->stepKind . ' must be refused: ' . $expectedReasonPart);
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString($expectedReasonPart, $refused->getMessage());
        }
        self::assertSame($recordedStepsBefore, FakeAgentConnectionAdapter::countRecordedSteps(), 'a refused step writes nothing');
    }

    /** A step as a tool call or an approved request builds it: no own reach, the owner's access, every root of the connection */
    protected function buildStep(
        string $stepKind,
        ?string $itemId = null,
        ?string $parentFolderId = null,
        ?string $fileName = null,
        ?string $contentReference = null,
        ?string $requiredRevisionId = null,
        ?string $documentKind = null
    ): AgentConnectionOperation {
        $agentConnectionOperation = AgentConnectionOperation::create(
            $this->agentConnection,
            AgentConnectionPermission::CAPABILITY_FILES,
            (string)AgentConnectionDriveStepsService::operationOfStep($stepKind),
            'driveStep',
            self::OWNER_ACCOUNT_ID,
            null
        );
        $stepArguments = AgentConnectionStepArguments::forDriveStep($stepKind, requiredRevisionId: $requiredRevisionId);
        $stepArguments->itemId = $itemId;
        $stepArguments->parentFolderId = $parentFolderId;
        $stepArguments->fileName = $fileName;
        $stepArguments->contentReference = $contentReference;
        $stepArguments->documentKind = $documentKind;
        $agentConnectionOperation->stepArguments = $stepArguments;
        return $agentConnectionOperation;
    }

    protected function getItem(string $itemId): AgentConnectionDriveItem
    {
        return (new FakeAgentConnectionAdapter())->getDriveItem($itemId);
    }
}
