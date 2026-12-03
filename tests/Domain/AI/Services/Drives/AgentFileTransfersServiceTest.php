<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Entities\Drives\AgentDriveListing;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDrivePath;
use DDD\Domain\AI\Services\Drives\AgentDriveFolderTarget;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFileTransfersService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The transfer primitive behind copyFiles (R1): a folder with subfolders keeps its structure in the target (today's
 * copyFiles copies files only, flat), files and folders mix in one call, empty folders are made by a store that makes
 * folders (named as left out by one that does not), the inline cap refuses the whole plan before anything is written,
 * and a read-only target refuses.
 */
class AgentFileTransfersServiceTest extends UnitTestCase
{
    protected InMemoryAgentDriveStore $agentDriveStore;

    protected AgentDriveStoresService $agentDriveStoresService;

    protected function setUp(): void
    {
        parent::setUp();
        // a store whose listing answers the direct children of a folder, as a real store does
        $this->agentDriveStore = new class () extends InMemoryAgentDriveStore {
            public function listDriveFiles(AgentToolCallProvenance $callProvenance, AgentDrivePath $agentDrivePath, ?string $cursor, int $limit): AgentDriveListing
            {
                $agentDriveListing = new AgentDriveListing();
                $agentDriveListing->agentDriveMount = $agentDrivePath->agentDriveMount;
                $agentDriveListing->path = $agentDrivePath->getWorkspacePath();
                $agentDriveListing->agentDriveFiles = new AgentDriveFiles();
                foreach ($this->referencesByPath as $path => $reference) {
                    if (dirname($path) === $agentDriveListing->path) {
                        $agentDriveFile = $this->buildFile($path, $reference);
                        $agentDriveListing->agentDriveFiles->add($agentDriveFile);
                    }
                }
                return $agentDriveListing;
            }
        };
        $this->agentDriveStore->referencesByPath = [
            'reports/Plan.md' => 'drive/1',
            'drivespaces/library/Vorlagen' => 'drive/10',
            'drivespaces/library/Vorlagen/Deck.pptx' => 'drive/11',
            'drivespaces/library/Vorlagen/2026' => 'drive/12',
            'drivespaces/library/Vorlagen/2026/Brief.docx' => 'drive/13',
            'drivespaces/library/Vorlagen/2026/Logo.svg' => 'drive/14',
        ];
        $this->agentDriveStore->folderPaths = ['drivespaces/library/Vorlagen', 'drivespaces/library/Vorlagen/2026'];
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([$this->agentDriveStore]);
    }

    public function testAFolderWithSubfoldersKeepsItsStructureInTheTarget(): void
    {
        $agentFileTransfersService = new AgentFileTransfersService();
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $agentDriveMounts = $this->agentDriveStoresService->findMountsOfCall($callProvenance);

        $agentFileTransferPlan = $agentFileTransfersService->planTransfer($this->agentDriveStoresService, $callProvenance, $agentDriveMounts, ['drivespaces/library/Vorlagen', 'reports/Plan.md'], 'offer');
        self::assertSame(1, $agentFileTransferPlan->expandedFolderCount);
        self::assertSame(['offer/Vorlagen' => 1, 'offer/Vorlagen/2026' => 2, 'offer' => 1], $this->countSourcesByFolder($agentFileTransferPlan->groupSourcePathsByTargetFolder()));

        $agentDriveSaveResult = $agentFileTransfersService->executeTransfer($this->agentDriveStoresService, $callProvenance, $agentFileTransferPlan);
        self::assertSame([
            'drivespaces/library/Vorlagen/Deck.pptx -> offer/Vorlagen/Deck.pptx',
            'drivespaces/library/Vorlagen/2026/Brief.docx -> offer/Vorlagen/2026/Brief.docx',
            'drivespaces/library/Vorlagen/2026/Logo.svg -> offer/Vorlagen/2026/Logo.svg',
            'reports/Plan.md -> offer/Plan.md',
        ], $this->agentDriveStore->savedLines, 'three store calls for three folders, the files below their own subfolder');
        self::assertSame('Copied 4 file(s) into offer, 1 folder(s) with their structure.', AgentFileTransfersService::buildSummaryLine($agentFileTransferPlan, $agentDriveSaveResult));
    }

    public function testEmptyFoldersAreMadeByAStoreThatMakesFolders(): void
    {
        $folderStore = new class () extends InMemoryAgentDriveStore implements AgentDriveFolderTarget {
            /** @var string[] */
            public array $madeFolders = [];

            public function listDriveFiles(AgentToolCallProvenance $callProvenance, AgentDrivePath $agentDrivePath, ?string $cursor, int $limit): AgentDriveListing
            {
                $agentDriveListing = new AgentDriveListing();
                $agentDriveListing->agentDriveMount = $agentDrivePath->agentDriveMount;
                $agentDriveListing->path = $agentDrivePath->getWorkspacePath();
                $agentDriveListing->agentDriveFiles = new AgentDriveFiles();
                foreach ($this->referencesByPath as $path => $reference) {
                    if (dirname($path) === $agentDriveListing->path) {
                        $agentDriveFile = $this->buildFile($path, $reference);
                        $agentDriveListing->agentDriveFiles->add($agentDriveFile);
                    }
                }
                return $agentDriveListing;
            }

            public function ensureDriveFolder(AgentToolCallProvenance $callProvenance, AgentDriveMount $targetMount, string $folderPath): string
            {
                $this->madeFolders[] = $folderPath;
                return $targetMount->getPathPrefix() . $folderPath;
            }
        };
        $folderStore->referencesByPath = [
            'drivespaces/library/Vorlagen' => 'drive/10',
            'drivespaces/library/Vorlagen/Deck.pptx' => 'drive/11',
            'drivespaces/library/Vorlagen/Leer' => 'drive/15',
            'drivespaces/library/Vorlagen/Außen' => 'drive/16',
            'drivespaces/library/Vorlagen/Außen/Innen' => 'drive/17',
            'drivespaces/library/Archiv' => 'drive/20',
        ];
        $folderStore->folderPaths = ['drivespaces/library/Vorlagen', 'drivespaces/library/Vorlagen/Leer', 'drivespaces/library/Vorlagen/Außen', 'drivespaces/library/Vorlagen/Außen/Innen', 'drivespaces/library/Archiv'];
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveStores([$folderStore]);
        $agentFileTransfersService = new AgentFileTransfersService();
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $agentDriveMounts = $agentDriveStoresService->findMountsOfCall($callProvenance);

        $agentFileTransferPlan = $agentFileTransfersService->planTransfer($agentDriveStoresService, $callProvenance, $agentDriveMounts, ['drivespaces/library/Vorlagen', 'drivespaces/library/Archiv'], 'offer');
        self::assertSame(['offer/Vorlagen/Leer', 'offer/Vorlagen/Außen/Innen', 'offer/Archiv'], $agentFileTransferPlan->emptyFolderPaths, 'only the folders no file part makes; a selected empty folder too');
        $agentDriveSaveResult = $agentFileTransfersService->executeTransfer($agentDriveStoresService, $callProvenance, $agentFileTransferPlan);
        self::assertSame(['offer/Vorlagen/Leer', 'offer/Vorlagen/Außen/Innen', 'offer/Archiv'], $folderStore->madeFolders);
        self::assertSame(['offer/Vorlagen/Leer', 'offer/Vorlagen/Außen/Innen', 'offer/Archiv'], $agentDriveSaveResult->createdFolderPaths);
        self::assertSame([], $agentDriveSaveResult->refusedLines);
        self::assertSame('Copied 1 file(s) into offer, 2 folder(s) with their structure, 3 empty folder(s) made.', AgentFileTransfersService::buildSummaryLine($agentFileTransferPlan, $agentDriveSaveResult));

        // a store that makes no folders: the empty folders are named as left out, the files are copied
        $this->agentDriveStore->referencesByPath['drivespaces/library/Vorlagen/Leer'] = 'drive/15';
        $this->agentDriveStore->folderPaths[] = 'drivespaces/library/Vorlagen/Leer';
        $plainPlan = $agentFileTransfersService->planTransfer($this->agentDriveStoresService, $callProvenance, $this->agentDriveStoresService->findMountsOfCall($callProvenance), ['drivespaces/library/Vorlagen'], 'offer');
        $plainResult = $agentFileTransfersService->executeTransfer($this->agentDriveStoresService, $callProvenance, $plainPlan);
        self::assertSame([], $plainResult->createdFolderPaths);
        self::assertSame(['offer/Vorlagen/Leer/: an empty folder; this drive makes folders only with a file in them'], $plainResult->refusedLines);
        self::assertCount(3, $this->agentDriveStore->savedLines);
    }

    public function testAboveTheInlineCapNothingIsWritten(): void
    {
        for ($fileNumber = 0; $fileNumber <= AgentFileTransfersService::MAXIMUM_INLINE_PARTS; $fileNumber++) {
            $this->agentDriveStore->referencesByPath['drivespaces/library/Vorlagen/f' . $fileNumber . '.txt'] = 'drive/' . (500 + $fileNumber);
        }
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        try {
            (new AgentFileTransfersService())->planTransfer($this->agentDriveStoresService, $callProvenance, $this->agentDriveStoresService->findMountsOfCall($callProvenance), ['drivespaces/library/Vorlagen'], 'offer');
            self::fail('more than the cap is refused as a whole');
        } catch (BadRequestException $refused) {
            self::assertStringContainsString('one copy takes at most ' . AgentFileTransfersService::MAXIMUM_INLINE_PARTS, $refused->getMessage());
        }
        self::assertSame([], $this->agentDriveStore->savedLines);
    }

    public function testAReadOnlyTargetAndAReferenceAsTargetAreRefused(): void
    {
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $agentDriveMounts = $this->agentDriveStoresService->findMountsOfCall($callProvenance);
        self::assertSame(AgentDriveMount::MODE_READ_ONLY, $this->agentDriveStore->libraryMode);
        try {
            (new AgentFileTransfersService())->planTransfer($this->agentDriveStoresService, $callProvenance, $agentDriveMounts, ['reports/Plan.md'], 'drivespaces/library/Neu');
            self::fail('the library is read-only here');
        } catch (ForbiddenException $readOnly) {
            self::assertStringContainsString('drivespaces/library is read-only', $readOnly->getMessage());
        }
        $this->expectException(BadRequestException::class);
        (new AgentFileTransfersService())->planTransfer($this->agentDriveStoresService, $callProvenance, $agentDriveMounts, ['reports/Plan.md'], 'drive/1');
    }

    /** @return array<string, int> the number of sources per target folder */
    protected function countSourcesByFolder(\DDD\Domain\AI\Entities\Drives\AgentFileTransferFolders $agentFileTransferFolders): array
    {
        $sourceCountsByFolder = [];
        foreach ($agentFileTransferFolders->getElements() as $agentFileTransferFolder) {
            $sourceCountsByFolder[$agentFileTransferFolder->targetFolderPath] = $agentFileTransferFolder->sourcePaths->count();
        }
        return $sourceCountsByFolder;
    }
}
