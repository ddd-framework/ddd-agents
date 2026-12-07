<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionFileTargetPlace;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentStepConfirmationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The typed preview of a drive write (`DRIVE_ITEM_CHANGE`, D6): each change family builds its data from the step's
 * arguments and the place the gate read (the item as the provider answered then, no read of its own), excerpts, rows
 * and names cut to their limits and the whole below `AgentStepPreview::MAX_DATA_BYTES`; a file write held for the
 * owner's click stores the preview on its `AgentStepConfirmation`.
 */
class DriveStepPreviewTest extends UnitTestCase
{
    protected AgentConnectionOperationsService $operationsService;

    protected DriveTestStepsService $driveStepsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'shared-team', 'name' => 'Team-Ablage', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => 'shared-team', 'version' => '1'],
            ['id' => 'folder-kunden', 'name' => 'Kunden', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['shared-team'], 'driveId' => 'shared-team', 'version' => '1'],
            ['id' => 'folder-berg', 'name' => 'Berg', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['folder-kunden'], 'driveId' => 'shared-team', 'version' => '1'],
            [
                'id' => 'file-angebot', 'name' => 'angebot_final_v3.docx', 'parents' => ['folder-berg'], 'driveId' => 'shared-team', 'version' => '4',
                'mimeType' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'size' => '48211',
                'modifiedTime' => '2026-11-30T09:12:00+00:00', 'lastModifyingUser' => ['displayName' => 'Anna Berg'],
                'webViewLink' => 'https://drive.google.com/file/d/file-angebot/view',
            ],
            ['id' => 'file-unsafe-link', 'name' => 'notes.txt', 'mimeType' => 'text/plain', 'parents' => ['folder-berg'], 'driveId' => 'shared-team', 'version' => '2', 'webViewLink' => 'javascript:alert(1)'],
        ]]]);
        $this->driveStepsService = new DriveTestStepsService();
        $driveStepsService = $this->driveStepsService;
        $this->operationsService = new class ($driveStepsService) extends AgentConnectionOperationsService {
            public function __construct(protected AgentConnectionDriveStepsService $previewDriveStepsService)
            {
            }

            protected function findDriveAdapterOfConnection(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
            {
                return new FakeAgentConnectionAdapter();
            }

            protected function getDriveStepsService(): AgentConnectionDriveStepsService
            {
                return $this->previewDriveStepsService;
            }
        };
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 6;
        $this->agentConnection->displayName = 'Anna (Google)';
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->externalAddress = 'anna@fake.invalid';
    }

    public function testARenameNamesTheItemAsReadForTheStepAndItsNewName(): void
    {
        $agentConnectionOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::STEP_RENAME, 'file-angebot');
        $agentConnectionOperation->stepArguments->fileName = 'Angebot Hochzeitstorte Berg.docx';

        $this->operationsService->addFileTargetLine($agentConnectionOperation);

        $stepPreview = $agentConnectionOperation->stepPreview;
        self::assertSame(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, $stepPreview?->kind);
        self::assertSame([
            'change' => 'RENAME',
            'connectionName' => 'Anna (Google)',
            'provider' => AgentConnection::PROVIDER_FAKE,
            'driveName' => 'Team-Ablage',
            'folderPath' => 'Kunden/Berg',
            'item' => [
                'name' => 'angebot_final_v3.docx',
                'kind' => AgentConnectionDriveItem::KIND_FILE,
                'mimeType' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'sizeBytes' => 48211,
                'modifiedAt' => '2026-11-30T09:12:00+00:00',
                'modifiedByName' => 'Anna Berg',
                'webViewLink' => 'https://drive.google.com/file/d/file-angebot/view',
            ],
            'newName' => 'Angebot Hochzeitstorte Berg.docx',
        ], $stepPreview->data);
    }

    public function testAMoveNamesTheTargetFolderAndATrashTheFolderTheItemLeaves(): void
    {
        $moveOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::STEP_MOVE, 'file-angebot');
        $moveOperation->stepArguments->parentFolderId = 'folder-kunden';
        $this->operationsService->addFileTargetLine($moveOperation);
        $moveData = $moveOperation->stepPreview?->data ?? [];
        self::assertSame('MOVE', $moveData['change']);
        self::assertSame('Kunden', $moveData['toFolderPath']);
        self::assertArrayNotHasKey('folderPath', $moveData, 'the current folder of a moved item is not read for the preview');
        self::assertSame('angebot_final_v3.docx', $moveData['item']['name']);

        $trashOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_DELETE, AgentConnectionDriveStepsService::STEP_TRASH, 'file-angebot');
        $this->operationsService->addFileTargetLine($trashOperation);
        $trashData = $trashOperation->stepPreview?->data ?? [];
        self::assertSame('TRASH', $trashData['change']);
        self::assertSame('Kunden/Berg', $trashData['folderPath']);
        self::assertSame('Team-Ablage', $trashData['driveName']);
        self::assertArrayNotHasKey('toFolderPath', $trashData);
    }

    public function testANewTextFileNamesItsTextCutToTheExcerptLimit(): void
    {
        $agentConnectionOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createFile', 1, null);
        $agentConnectionOperation->stepArguments->fileName = 'notiz.txt';
        $agentConnectionOperation->stepArguments->fileText = str_repeat('a', AgentConnectionDriveStepsService::PREVIEW_TEXT_EXCERPT_CHARACTERS + 40);
        $agentConnectionOperation->stepArguments->parentFolderId = 'folder-berg';

        $this->operationsService->addFileTargetLine($agentConnectionOperation);

        $previewData = $agentConnectionOperation->stepPreview?->data ?? [];
        self::assertSame('CREATE_FILE', $previewData['change']);
        self::assertSame('Kunden/Berg', $previewData['folderPath'], 'the folder the new file lands in');
        self::assertSame(['name' => 'notiz.txt', 'kind' => 'FILE', 'mimeType' => 'text/plain', 'sizeBytes' => AgentConnectionDriveStepsService::PREVIEW_TEXT_EXCERPT_CHARACTERS + 40], $previewData['item']);
        self::assertSame(AgentConnectionDriveStepsService::PREVIEW_TEXT_EXCERPT_CHARACTERS, mb_strlen($previewData['textExcerpt']));
        self::assertStringEndsWith('…', $previewData['textExcerpt']);
    }

    public function testTheCreatingStepsNameTheNewItemByItsKind(): void
    {
        $folderData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_CREATE_FOLDER, ['fileName' => 'Silvester 2026', 'parentFolderId' => 'folder-berg']);
        self::assertSame(['name' => 'Silvester 2026', 'kind' => 'FOLDER', 'mimeType' => 'application/vnd.google-apps.folder'], $folderData['item']);
        self::assertSame('Bestellungen', $folderData['folderPath']);

        $uploadData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_UPLOAD, ['fileName' => 'logo.png', 'contentReference' => 'driveBlob/12']);
        self::assertSame(['name' => 'logo.png', 'kind' => 'FILE'], $uploadData['item'], 'the bytes of an upload are not opened for the preview');

        $sheetData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT, ['fileName' => 'Bestellungen 2027', 'documentKind' => 'GOOGLE_SHEET', 'range' => 'A1', 'rowsJson' => '[["Kunde","Menge"],["Berg",3]]']);
        self::assertSame('application/vnd.google-apps.spreadsheet', $sheetData['item']['mimeType']);
        self::assertSame([['Kunde', 'Menge'], ['Berg', 3]], $sheetData['rows']);
        self::assertSame(2, $sheetData['rowCount']);

        $docData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT, ['fileName' => 'Protokoll', 'documentKind' => 'GOOGLE_DOC', 'fileText' => 'Erste Zeile']);
        self::assertSame('GOOGLE_DOC', $docData['item']['kind']);
        self::assertSame('Erste Zeile', $docData['textExcerpt']);
    }

    public function testASheetWriteNamesAtMostTwentyRowsOfTenCellsEachCut(): void
    {
        $longCell = str_repeat('z', AgentConnectionDriveStepsService::PREVIEW_CELL_CHARACTERS + 20);
        $rows = [];
        for ($rowIndex = 0; $rowIndex < 30; $rowIndex++) {
            $rows[] = array_merge([$longCell, $rowIndex, true, null], array_fill(0, 12, 'x'));
        }
        $previewData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_UPDATE_SHEET, ['range' => 'Tabelle1!A1:P30', 'rowsJson' => (string)json_encode($rows), 'readFingerprint' => 'f']);

        self::assertSame('UPDATE_SHEET', $previewData['change']);
        self::assertSame('Tabelle1!A1:P30', $previewData['range']);
        self::assertCount(AgentConnectionDriveStepsService::PREVIEW_MAXIMUM_ROWS, $previewData['rows']);
        self::assertSame(30, $previewData['rowCount']);
        self::assertCount(AgentConnectionDriveStepsService::PREVIEW_MAXIMUM_CELLS_PER_ROW, $previewData['rows'][0]);
        self::assertSame(AgentConnectionDriveStepsService::PREVIEW_CELL_CHARACTERS, mb_strlen($previewData['rows'][0][0]));
        self::assertSame([7, true, ''], array_slice($previewData['rows'][7], 1, 3), 'numbers and truth values stay, an empty cell is empty');

        $appendData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_APPEND_SHEET, ['range' => 'A:B', 'rowsJson' => '[["neu",1]]']);
        self::assertSame([['neu', 1]], $appendData['rows']);
    }

    public function testACommentOrReplyNamesItsTextAndAResolveNone(): void
    {
        $commentData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_COMMENT, ['itemId' => 'file-angebot', 'commentContent' => str_repeat('c', 400)]);
        self::assertSame(AgentConnectionDriveStepsService::PREVIEW_COMMENT_EXCERPT_CHARACTERS, mb_strlen($commentData['commentExcerpt']));
        self::assertSame('angebot_final_v3.docx', $commentData['item']['name']);

        $replyData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_REPLY, ['itemId' => 'file-angebot', 'commentId' => 'c1', 'commentContent' => 'Passt so.']);
        self::assertSame('Passt so.', $replyData['commentExcerpt']);

        $resolveData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_RESOLVE, ['itemId' => 'file-angebot', 'commentId' => 'c1']);
        self::assertSame('RESOLVE', $resolveData['change']);
        self::assertArrayNotHasKey('commentExcerpt', $resolveData);
    }

    public function testTheEditsAndAContentReplacementNameTheItem(): void
    {
        foreach ([AgentConnectionDriveStepsService::STEP_EDIT_DOC, AgentConnectionDriveStepsService::STEP_EDIT_SLIDES, AgentConnectionDriveStepsService::STEP_REPLACE_CONTENT] as $stepKind) {
            $previewData = $this->buildPreviewData($stepKind, ['itemId' => 'file-angebot', 'requiredRevisionId' => '4']);
            self::assertSame($stepKind, $previewData['change']);
            self::assertSame('angebot_final_v3.docx', $previewData['item']['name'], $stepKind);
            self::assertArrayNotHasKey('textExcerpt', $previewData, $stepKind);
        }
    }

    public function testABatchCopyNamesHowManyAndTheFirstNames(): void
    {
        $copyParts = [['name' => 'Archiv', 'folderPath' => '', 'isFolder' => true]];
        for ($partIndex = 1; $partIndex <= 7; $partIndex++) {
            $copyParts[] = ['name' => "rechnung-$partIndex.pdf", 'folderPath' => 'November', 'sourceItemId' => "src-$partIndex"];
        }
        $previewData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_COPY_BATCH, ['parentFolderId' => 'folder-berg', 'copyPartsJson' => (string)json_encode($copyParts)]);

        self::assertSame('COPY_BATCH', $previewData['change']);
        self::assertSame(8, $previewData['itemCount']);
        self::assertSame(['Archiv/', 'rechnung-1.pdf', 'rechnung-2.pdf', 'rechnung-3.pdf', 'rechnung-4.pdf'], $previewData['itemNames']);
        self::assertArrayNotHasKey('item', $previewData, 'a copy has no single item');
        self::assertSame('Bestellungen', $previewData['folderPath'], 'the folder the copy lands in');
    }

    public function testAProviderLinkIsKeptOnlyAsHttps(): void
    {
        $agentConnectionOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_DELETE, AgentConnectionDriveStepsService::STEP_TRASH, 'file-unsafe-link');

        $this->operationsService->addFileTargetLine($agentConnectionOperation);

        self::assertArrayNotHasKey('webViewLink', $agentConnectionOperation->stepPreview?->data['item'] ?? []);
    }

    public function testNoDriveWriteHasNoPreview(): void
    {
        $mailOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND, 'sendMail', 1, null);
        self::assertNull($this->driveStepsService->buildStepPreview($mailOperation));

        $fileOperationWithoutName = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createFile', 1, null);
        self::assertNull($this->driveStepsService->buildStepPreview($fileOperationWithoutName));
        self::assertNull(AgentConnectionDriveStepsService::findStepPreviewChange(AgentConnectionStepArguments::forDriveStep('UNKNOWN')));
    }

    public function testThePreviewStaysBelowItsByteLimit(): void
    {
        $rows = array_fill(0, 20, array_fill(0, 10, str_repeat('€', 200)));
        $previewData = $this->buildPreviewData(AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT, [
            'fileName' => str_repeat('n', 255),
            'documentKind' => 'GOOGLE_SHEET',
            'range' => 'A1',
            'rowsJson' => (string)json_encode($rows),
        ]);

        self::assertNotSame([], $previewData, 'cut, not dropped');
        self::assertLessThanOrEqual(AgentStepPreview::MAX_DATA_BYTES, strlen((string)json_encode($previewData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
        self::assertGreaterThan(0, count($previewData['rows']));
        self::assertLessThan(20, count($previewData['rows']), 'rows are cut first');
        self::assertSame(20, $previewData['rowCount']);
    }

    public function testAFileWriteHeldForTheOwnersClickStoresThePreviewOnItsStep(): void
    {
        $callProvenance = new AgentToolCallProvenance(conversationId: 71, toolName: 'renameFile');
        $callProvenance->toolCallId = 'call_rename';
        $callProvenance->toolPackageClass = 'DDD\\Presentation\\Mcp\\Client\\Connections\\AgentConnectionsFilesMCPPackage';
        $callProvenance->toolArguments = ['itemId' => 'file-angebot', 'newName' => 'Angebot Berg.docx'];
        $agentConnectionOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::STEP_RENAME, 'file-angebot', $callProvenance);
        $agentConnectionOperation->stepArguments->fileName = 'Angebot Berg.docx';
        $this->operationsService->addFileTargetLine($agentConnectionOperation);
        // what the gate hands the consent step of an attended write (runOutwardStep)
        $ownerConsentRequest = OwnerConsentRequest::forAction('renameFile', 'update through Anna (Google)', (string)$agentConnectionOperation->consentStepLine, (string)$agentConnectionOperation->consentConsequenceLine, $agentConnectionOperation->getContentHash());
        $ownerConsentRequest->withStepProposalWidget($agentConnectionOperation->stepProposalWidget)->withStepPreview($agentConnectionOperation->stepPreview);
        $conversation = new AIConversation();
        $conversation->id = 71;
        $conversation->accountId = 1;
        $stepConfirmationsService = new InMemoryAgentStepConfirmationsService();

        $agentStepConfirmation = $stepConfirmationsService->openForStep($callProvenance, $conversation, $ownerConsentRequest);

        self::assertSame(InMemoryAgentStepConfirmationsService::STORED_STEP_ID, $agentStepConfirmation?->id);
        self::assertSame(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, $agentStepConfirmation->preview?->kind);
        self::assertSame('Angebot Berg.docx', $agentStepConfirmation->preview->data['newName']);
        self::assertSame('angebot_final_v3.docx', $agentStepConfirmation->preview->data['item']['name']);
    }

    protected function buildDriveStep(string $operation, string $stepKind, string $itemId, ?AgentToolCallProvenance $callProvenance = null): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, $operation, 'driveStep', 1, $callProvenance);
        $agentConnectionOperation->stepArguments = AgentConnectionStepArguments::forDriveStep($stepKind);
        $agentConnectionOperation->stepArguments->itemId = $itemId;
        return $agentConnectionOperation;
    }

    /**
     * The preview data of a step whose place is given (the drive "Team-Ablage", the folder "Bestellungen" for a create,
     * else "Kunden/Berg" with the item as read), built by the drive steps service alone.
     *
     * @param array<string, string> $stepValues
     * @return array<string, mixed>
     */
    protected function buildPreviewData(string $stepKind, array $stepValues): array
    {
        $operation = AgentConnectionDriveStepsService::operationOfStep($stepKind) ?? AgentConnectionAction::OPERATION_UPDATE;
        $agentConnectionOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, $operation, 'driveStep', 1, null);
        $agentConnectionOperation->stepArguments = AgentConnectionStepArguments::forDriveStep($stepKind);
        foreach ($stepValues as $stepArgumentName => $stepArgumentValue) {
            $agentConnectionOperation->stepArguments->{$stepArgumentName} = $stepArgumentValue;
        }
        $fileTargetPlace = new AgentConnectionFileTargetPlace();
        $fileTargetPlace->driveName = 'Team-Ablage';
        if (isset($stepValues['itemId'])) {
            $fileTargetPlace->folderNames = ['Kunden', 'Berg'];
            $fileTargetPlace->item = (new FakeAgentConnectionAdapter())->getDriveItem($stepValues['itemId']);
            $fileTargetPlace->currentItemName = $fileTargetPlace->item->name;
        } else {
            $fileTargetPlace->folderNames = ['Bestellungen'];
        }
        $agentConnectionOperation->fileTargetPlace = $fileTargetPlace;
        return $this->driveStepsService->buildStepPreview($agentConnectionOperation)?->data ?? [];
    }
}
