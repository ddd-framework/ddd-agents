<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionUnsafeNameException;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionDriveResultMcpResponseDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionFileCreateRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionItemRenameRequestDto;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Names of a connected drive on the owner's card: a stored name with a control, text-direction or invisible character
 * is shown as `<U+202E>` in the target line, the consent lines, the drive change preview and the refusals; a new name
 * with one (a new file, folder or document, a rename, a part of a batch copy) is refused with NAME_UNSAFE_CHARACTERS
 * before any card or provider call (Core's `UnsafeNameCharacters`, the rule of the drive packages). Lines of clean names
 * stay byte-identical.
 */
class AgentConnectionUnsafeNamesTest extends UnitTestCase
{
    public const string SPOOFED_NAME = "Invoice\u{202E}fdp.exe";

    protected AgentConnectionOperationsService $operationsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'shared-team', 'name' => "Team\u{2066}-Ablage", 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => 'shared-team', 'version' => '1'],
            ['id' => 'folder-berichte', 'name' => "Ber\u{200B}ichte", 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['shared-team'], 'driveId' => 'shared-team', 'version' => '1'],
            ['id' => 'file-spoofed', 'name' => self::SPOOFED_NAME, 'mimeType' => 'application/pdf', 'parents' => ['folder-berichte'], 'driveId' => 'shared-team', 'version' => '2'],
        ]]]);
        $this->operationsService = new class () extends AgentConnectionOperationsService {
            protected function findDriveAdapterOfConnection(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
            {
                return new FakeAgentConnectionAdapter();
            }

            protected function requireUsableConnection(AgentConnectionOperation $agentConnectionOperation): void
            {
            }
        };
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 6;
        $this->agentConnection->displayName = "Büro\u{202E}";
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->externalAddress = 'owner@fake.invalid';
    }

    public function testTheTargetLineShowsEveryNameEscaped(): void
    {
        $renameOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::STEP_RENAME);
        $renameOperation->stepArguments->fileName = 'Rechnung.pdf';

        self::assertSame(
            'Where: account owner@fake.invalid · connection Büro<U+202E> · drive Team<U+2066>-Ablage · target Ber<U+200B>ichte/Rechnung.pdf',
            $this->operationsService->buildFileTargetLine($renameOperation)
        );
    }

    public function testTheConsentLinesShowStoredNamesEscapedAndKeepTheText(): void
    {
        $trashOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_DELETE, AgentConnectionDriveStepsService::STEP_TRASH);
        $this->operationsService->addFileTargetLine($trashOperation);
        self::assertSame('move "Invoice<U+202E>fdp.exe" from the folder "Ber<U+200B>ichte" of the drive "Team<U+2066>-Ablage" to the trash', $trashOperation->consentStepLine);
        self::assertStringContainsString('connection Büro<U+202E>', $trashOperation->approvalSummary);
        self::assertSame(0, preg_match(UnsafeNameCharacters::UNSAFE_NAME_CHARACTERS_PATTERN, $trashOperation->approvalSummary), 'no raw character on the approval request');

        $createOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createFile', 1, null);
        $createOperation->stepArguments->fileName = 'Notiz.txt';
        $createOperation->stepArguments->fileText = "Zeile eins\nZeile zwei";
        $createOperation->stepArguments->parentFolderId = 'folder-berichte';
        $this->operationsService->addFileTargetLine($createOperation);
        self::assertSame("create the text file \"Notiz.txt\" with the text \"Zeile eins\nZeile zwei\" in the folder \"Ber<U+200B>ichte\" of the drive \"Team<U+2066>-Ablage\"", $createOperation->consentStepLine, 'the names escaped, the file\'s text as it is');
    }

    public function testTheDriveChangePreviewShowsNamesEscaped(): void
    {
        $trashOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_DELETE, AgentConnectionDriveStepsService::STEP_TRASH);
        $this->operationsService->addFileTargetLine($trashOperation);
        $previewData = $trashOperation->stepPreview?->data ?? [];

        self::assertSame('Büro<U+202E>', $previewData['connectionName'] ?? null);
        self::assertSame('Team<U+2066>-Ablage', $previewData['driveName'] ?? null);
        self::assertSame('Ber<U+200B>ichte', $previewData['folderPath'] ?? null);
        self::assertSame('Invoice<U+202E>fdp.exe', $previewData['item']['name'] ?? null);
    }

    public function testNewNamesWithUnsafeCharactersAreRefusedBeforeTheCard(): void
    {
        $createOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createFile', 1, null);
        $createOperation->stepArguments->fileName = self::SPOOFED_NAME;
        $createOperation->stepArguments->fileText = 'x';
        $this->assertRefusedForCharacters($createOperation, 'U+202E');

        foreach ([AgentConnectionDriveStepsService::STEP_RENAME, AgentConnectionDriveStepsService::STEP_CREATE_FOLDER, AgentConnectionDriveStepsService::STEP_UPLOAD, AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT] as $stepKind) {
            $stepOperation = $this->buildDriveStep((string)AgentConnectionDriveStepsService::operationOfStep($stepKind), $stepKind);
            $stepOperation->stepArguments->fileName = "Rechnungen\u{200F}";
            $this->assertRefusedForCharacters($stepOperation, 'U+200F');
        }

        $joinersOnly = $this->buildDriveStep(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::STEP_RENAME);
        $joinersOnly->stepArguments->fileName = "\u{200D} ";
        $this->assertRefusedForCharacters($joinersOnly, 'joiners');

        $copyBatch = $this->buildDriveStep(AgentConnectionAction::OPERATION_CREATE, AgentConnectionDriveStepsService::STEP_COPY_BATCH);
        $copyBatch->stepArguments->copyPartsJson = (string)json_encode([['name' => 'a.pdf', 'folderPath' => ''], ['name' => 'b.pdf', 'folderPath' => "Archiv/Log\u{2066}o"]]);
        $this->assertRefusedForCharacters($copyBatch, 'U+2066');
    }

    public function testStoredNamesCleanNamesAndJoinersInsideANamePass(): void
    {
        $trashOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_DELETE, AgentConnectionDriveStepsService::STEP_TRASH);
        $this->operationsService->requireNewNamesWithoutUnsafeCharacters($trashOperation);

        foreach (['Rechnung März.pdf', "family \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}.png", "\u{0645}\u{06CC}\u{200C}\u{062E}\u{0648}\u{0627}\u{0647}\u{0645}.txt"] as $newName) {
            $renameOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::STEP_RENAME);
            $renameOperation->stepArguments->fileName = $newName;
            $this->operationsService->requireNewNamesWithoutUnsafeCharacters($renameOperation);
        }
        $copyBatch = $this->buildDriveStep(AgentConnectionAction::OPERATION_CREATE, AgentConnectionDriveStepsService::STEP_COPY_BATCH);
        $copyBatch->stepArguments->copyPartsJson = (string)json_encode([['name' => 'a.pdf', 'folderPath' => 'Archiv/2027']]);
        $this->operationsService->requireNewNamesWithoutUnsafeCharacters($copyBatch);
        $this->addToAssertionCount(1);
    }

    public function testTheGateRefusesTheStepBeforeAnyLevelCardOrProviderCall(): void
    {
        $renameOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::STEP_RENAME);
        $renameOperation->stepArguments->fileName = self::SPOOFED_NAME;
        try {
            $this->operationsService->runOutwardStep($renameOperation);
            self::fail('a spoofed new name passed the gate');
        } catch (AgentConnectionUnsafeNameException $unsafeNameException) {
            self::assertSame('NAME_UNSAFE_CHARACTERS', $unsafeNameException->reasonCode);
        }
        self::assertNull($renameOperation->consentStepLine, 'no card line was built');
        self::assertNull($renameOperation->fileTargetPlace, 'the provider was not read');
    }

    public function testTheToolsRefuseANewNameBeforeTheyResolveAnything(): void
    {
        $filesPackage = new class () extends AgentConnectionsFilesMCPPackage {
            public bool $reachedTheGate = false;

            public function __construct()
            {
            }

            protected function resolveItemReference(object $requestDto, AgentToolCallProvenance $callProvenance): void
            {
                $this->reachedTheGate = true;
            }

            protected function runDriveWrite(?string $connectionReference, string $itemId, AgentToolCallProvenance $callProvenance, string $toolName, string $operation, AgentConnectionStepArguments $stepArguments, string $approvalSummary, string $approvalContent, string $note): AgentConnectionDriveResultMcpResponseDto
            {
                $this->reachedTheGate = true;
                return new AgentConnectionDriveResultMcpResponseDto();
            }
        };
        $renameRequestDto = new AgentConnectionItemRenameRequestDto();
        $renameRequestDto->itemId = 'external/22';
        $renameRequestDto->newName = self::SPOOFED_NAME;
        $createRequestDto = new AgentConnectionFileCreateRequestDto();
        $createRequestDto->name = "Log\u{2066}o.txt";
        $createRequestDto->text = 'x';
        $createRequestDto->parentFolderId = 'external/23';
        foreach ([[fn () => $filesPackage->renameFile($renameRequestDto, AgentToolCallProvenance::forEvalHarness(null)), '<U+202E>'], [fn () => $filesPackage->createFile($createRequestDto, AgentToolCallProvenance::forEvalHarness(null)), '<U+2066>']] as [$toolCall, $shownCharacter]) {
            try {
                $toolCall();
                self::fail('a spoofed name reached the gate');
            } catch (AgentConnectionUnsafeNameException $unsafeNameException) {
                self::assertSame(UnsafeNameCharacters::REASON_CODE, $unsafeNameException->reasonCode);
                self::assertStringContainsString($shownCharacter, $unsafeNameException->getMessage());
            }
        }
        self::assertFalse($filesPackage->reachedTheGate);
    }

    protected function assertRefusedForCharacters(AgentConnectionOperation $agentConnectionOperation, string $expectedText): void
    {
        try {
            $this->operationsService->requireNewNamesWithoutUnsafeCharacters($agentConnectionOperation);
            self::fail('refused: ' . $agentConnectionOperation->stepArguments->stepKind);
        } catch (AgentConnectionUnsafeNameException $unsafeNameException) {
            self::assertSame(UnsafeNameCharacters::REASON_CODE, $unsafeNameException->reasonCode);
            self::assertStringContainsString($expectedText, $unsafeNameException->getMessage());
            self::assertSame(0, preg_match(UnsafeNameCharacters::UNSAFE_NAME_CHARACTERS_PATTERN, $unsafeNameException->getMessage()), 'the refusal shows no raw character');
        }
    }

    protected function buildDriveStep(string $operation, string $stepKind): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, $operation, 'driveStep', 1, null);
        $agentConnectionOperation->stepArguments = AgentConnectionStepArguments::forDriveStep($stepKind);
        $agentConnectionOperation->stepArguments->itemId = 'file-spoofed';
        return $agentConnectionOperation;
    }
}
