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
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDriveStepsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The batch copy into a connected drive (copyFiles, R1): ONE step for the whole copy (one approval), each part on its
 * own: missing subfolders are created once and reused, a source of the same connection is copied by the provider and
 * refused when its revision moved since the plan, bytes from elsewhere come by content reference, a taken name is
 * refused and never overwritten, a source outside the roots is refused, a folder part makes an empty folder.
 */
class DriveCopyBatchStepTest extends UnitTestCase
{
    protected InMemoryAgentConnectionDriveStepsService $stepsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'root-a', 'name' => 'Team A', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'file-a', 'name' => 'Notes.txt', 'mimeType' => 'text/plain', 'parents' => ['root-a'], 'headRevisionId' => '3', 'content' => 'notes'],
            ['id' => 'taken', 'name' => 'Taken.txt', 'mimeType' => 'text/plain', 'parents' => ['root-a'], 'headRevisionId' => '1', 'content' => 'mine'],
            ['id' => 'outside', 'name' => 'Private', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'secret', 'name' => 'Secret.txt', 'mimeType' => 'text/plain', 'parents' => ['outside'], 'headRevisionId' => '1', 'content' => 'x'],
        ]]]);
        $this->stepsService = new InMemoryAgentConnectionDriveStepsService();
        $this->stepsService->stepContentSource->contentByReference = ['testBlob/1' => 'deck bytes', 'testBlob/2' => 'letter bytes'];
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 41;
        $this->agentConnection->displayName = 'Team drive';
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $this->agentConnection->accountId = 1;
        $this->agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(AgentConnectionScopeBoundary::of('FOLDER', 'root-a'));
    }

    public function testOneStepCopiesEveryPartWithItsStructureAndRefusesPartsOnTheirOwn(): void
    {
        self::assertSame(AgentConnectionAction::OPERATION_CREATE, AgentConnectionDriveStepsService::operationOfStep(AgentConnectionDriveStepsService::STEP_COPY_BATCH));
        $sendResult = $this->stepsService->executeStep($this->buildBatch([
            ['name' => 'Deck.pptx', 'folderPath' => 'Vorlagen', 'contentReference' => 'testBlob/1'],
            ['name' => 'Brief.docx', 'folderPath' => 'Vorlagen/2026', 'contentReference' => 'testBlob/2'],
            ['name' => 'Notes.txt', 'folderPath' => 'Vorlagen', 'sourceItemId' => 'file-a', 'sourceRevisionId' => '3'],
            ['name' => 'Taken.txt', 'folderPath' => '', 'contentReference' => 'testBlob/1'],
            ['name' => 'Secret.txt', 'folderPath' => '', 'sourceItemId' => 'secret', 'sourceRevisionId' => '1'],
        ]));
        self::assertCount(3, $sendResult->writtenLines);
        self::assertStringStartsWith('Vorlagen/Deck.pptx → ', $sendResult->writtenLines[0]);
        self::assertStringStartsWith('Vorlagen/2026/Brief.docx → ', $sendResult->writtenLines[1]);
        self::assertCount(2, $sendResult->refusedLines);
        self::assertStringContainsString('Taken.txt: a file of this name lies there already', $sendResult->refusedLines[0]);
        self::assertStringContainsString('Secret.txt: ', $sendResult->refusedLines[1]);
        self::assertSame('mine', (new FakeAgentConnectionAdapter())->downloadDriveItem('taken', null, 100)->content, 'never overwritten');

        $fakeAdapter = new FakeAgentConnectionAdapter();
        $vorlagenFolders = array_values(array_filter($fakeAdapter->listFolderChildren('root-a', null, 100)->getElements(), static fn (AgentConnectionDriveItem $driveItem): bool => $driveItem->isFolder()));
        self::assertCount(1, $vorlagenFolders, 'each missing folder created once and reused');
        self::assertSame('Vorlagen', $vorlagenFolders[0]->name);
        $vorlagenChildren = array_map(static fn (AgentConnectionDriveItem $driveItem): string => $driveItem->name, $fakeAdapter->listFolderChildren($vorlagenFolders[0]->itemId, null, 100)->getElements());
        sort($vorlagenChildren);
        self::assertSame(['2026', 'Deck.pptx', 'Notes.txt'], $vorlagenChildren);
        self::assertStringContainsString('FILES:COPY_FILE', (string)json_encode(FakeAgentConnectionAdapter::$recordedSteps?->toObject(false)), 'a source of the same connection is copied by the provider');
    }

    public function testAFolderPartMakesItsFolderOnceAndAFileOfThatNameRefusesIt(): void
    {
        $sendResult = $this->stepsService->executeStep($this->buildBatch([
            ['name' => 'Leer', 'folderPath' => 'Kopie', 'isFolder' => true],
            ['name' => 'Innen', 'folderPath' => 'Kopie/Außen', 'isFolder' => true],
            ['name' => 'Notes.txt', 'folderPath' => 'Kopie', 'sourceItemId' => 'file-a', 'sourceRevisionId' => '3'],
            ['name' => 'Taken.txt', 'folderPath' => '', 'isFolder' => true],
        ]));
        self::assertCount(1, $sendResult->writtenLines, 'a folder part is no written file');
        self::assertCount(2, $sendResult->folderLines);
        self::assertStringStartsWith('Kopie/Leer/ → ', $sendResult->folderLines[0]);
        self::assertStringStartsWith('Kopie/Außen/Innen/ → ', $sendResult->folderLines[1]);
        self::assertCount(1, $sendResult->refusedLines);
        self::assertStringContainsString('Taken.txt: "Taken.txt" is a file, not a folder', $sendResult->refusedLines[0]);

        $fakeAdapter = new FakeAgentConnectionAdapter();
        $copyFolders = array_values(array_filter($fakeAdapter->listFolderChildren('root-a', null, 100)->getElements(), static fn (AgentConnectionDriveItem $driveItem): bool => $driveItem->isFolder()));
        self::assertSame(['Kopie'], array_map(static fn (AgentConnectionDriveItem $driveItem): string => $driveItem->name, $copyFolders), 'the parent made once, for the folder part and the file');
        $kopieChildren = array_map(static fn (AgentConnectionDriveItem $driveItem): string => $driveItem->name, $fakeAdapter->listFolderChildren($copyFolders[0]->itemId, null, 100)->getElements());
        sort($kopieChildren);
        self::assertSame(['Außen', 'Leer', 'Notes.txt'], $kopieChildren);
    }

    public function testASourceWhoseRevisionMovedSinceThePlanIsRefused(): void
    {
        $sendResult = $this->stepsService->executeStep($this->buildBatch([
            ['name' => 'Notes.txt', 'folderPath' => 'Kopie', 'sourceItemId' => 'file-a', 'sourceRevisionId' => '2'],
        ]));
        self::assertSame([], $sendResult->writtenLines);
        self::assertStringContainsString('the source changed since the copy was asked', $sendResult->refusedLines[0]);
    }

    public function testAnApprovedRequestRunsExactlyTheStoredPartsOnce(): void
    {
        $plannedStep = $this->buildBatch([
            ['name' => 'Deck.pptx', 'folderPath' => 'Freigabe', 'contentReference' => 'testBlob/1'],
        ]);
        // an approval stores the arguments and runs them later from the stored form
        $storedJson = $plannedStep->stepArguments->toStoredJson();
        $approvedStep = $this->buildBatch([]);
        $approvedStep->stepArguments = AgentConnectionStepArguments::fromStoredJson($storedJson);
        $approvedStep->approvedRequestId = 77;
        self::assertSame($plannedStep->getContentHash(), $approvedStep->getContentHash(), 'the yes covers exactly these parts');

        $sendResult = $this->stepsService->executeStep($approvedStep);
        self::assertCount(1, $sendResult->writtenLines);
        self::assertStringStartsWith('Freigabe/Deck.pptx → ', $sendResult->writtenLines[0]);

        $againResult = $this->stepsService->executeStep($approvedStep);
        self::assertSame([], $againResult->writtenLines, 'run again, the copy never overwrites what it wrote');
        self::assertStringContainsString('lies there already', $againResult->refusedLines[0]);
    }

    /** @param array<int, array<string, string|bool>> $copyParts */
    protected function buildBatch(array $copyParts): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'copyFiles', 1, null);
        $stepArguments = AgentConnectionStepArguments::forDriveStep(AgentConnectionDriveStepsService::STEP_COPY_BATCH);
        $stepArguments->parentFolderId = 'root-a';
        $stepArguments->copyPartsJson = (string)json_encode($copyParts);
        $agentConnectionOperation->stepArguments = $stepArguments;
        return $agentConnectionOperation;
    }
}
