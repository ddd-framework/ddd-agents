<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Documents\AgentDocumentSettings;
use DDD\Domain\AI\Entities\Drives\AgentConnectionItemReference;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Drives\AgentPictureFileKinds;
use DDD\Domain\AI\Services\Documents\AgentDocumentTextExtractionService;
use DDD\Domain\AI\Services\Drives\AgentConnectionItemReferenceResolver;
use DDD\Domain\AI\Services\Drives\AgentDriveReferenceResolver;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesFindRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFindMcpResponseDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * One findFiles round is enough to act (cause 1 of the routing misses: several search rounds): a folder hit carries
 * its first level, the answer names the next calls with the references, many files of one type point to the sandbox,
 * and the last line says whether more hits exist.
 */
class AgentDriveFindActionLinesTest extends UnitTestCase
{
    public function testTheAnswerCarriesFolderContentNextCallsTheSandboxHintAndTheEnd(): void
    {
        $inMemoryAgentDriveStore = new InMemoryAgentDriveStore();
        $inMemoryAgentDriveStore->referencesByPath = [
            'reports' => 'drive/9',
            'reports/Plan.md' => 'drive/1',
            'reports/Q1.pdf' => 'drive/2',
        ];
        $inMemoryAgentDriveStore->folderPaths = ['reports'];
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveStores([$inMemoryAgentDriveStore]);

        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $folderHit = $this->buildHit('reports', 'drive/9', true);
        $agentDriveFindAnswer->hits->add($folderHit);
        for ($invoiceNumber = 1; $invoiceNumber <= 4; $invoiceNumber++) {
            $fileHit = $this->buildHit('invoices/R' . $invoiceNumber . '.pdf', 'drive/2' . $invoiceNumber, false);
            $agentDriveFindAnswer->hits->add($fileHit);
        }
        $agentDriveMCPPackage = new class () extends AgentFilesMCPPackage {
            public function addActionLinesForTest(AgentDriveFindAnswer $agentDriveFindAnswer, AgentDriveStoresService $agentDriveStoresService, ?string $query = null): void
            {
                $requestDto = new AgentDriveFilesFindRequestDto();
                if ($query !== null) {
                    $requestDto->query = $query;
                }
                $this->addActionLines($agentDriveFindAnswer, $requestDto, $agentDriveStoresService, new AgentDocumentTextExtractionService(), AgentToolCallProvenance::forEvalHarness(null));
            }
        };
        $agentDriveMCPPackage->addActionLinesForTest($agentDriveFindAnswer, $agentDriveStoresService);
        $answerText = implode("\n", $agentDriveFindAnswer->lines);

        $guidanceText = implode("\n", $agentDriveFindAnswer->guidanceLines);

        self::assertStringContainsString('Inside reports/: Plan.md drive/1 · Q1.pdf drive/2', $answerText, 'no listFiles needed after a folder hit');
        self::assertStringContainsString('Next, in ONE round: readDocument per file (drive/21, drive/22, drive/23, drive/24)', $guidanceText);
        self::assertStringContainsString('showFiles {"paths": ["drive/21","drive/22","drive/23","drive/24"]}', $guidanceText);
        self::assertStringContainsString('Computing over these 4 .pdf files (sums, counts, fields): Agent.Sandbox.Shell with `drive get <path>`', $guidanceText);
        self::assertSame('No further hits: act on these; search again only with another term.', end($agentDriveFindAnswer->guidanceLines), 'the end goes beside the result, not into it');
        foreach (['No further hits', 'Next, in ONE round', 'showFiles', 'Agent.Sandbox.Shell'] as $platformGuidance) {
            self::assertStringNotContainsString($platformGuidance, $answerText, 'the platform\'s own guidance stays out of the screened result');
        }

        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $agentDriveMCPPackage->addActionLinesForTest($agentDriveFindAnswer, $agentDriveStoresService);
        self::assertSame(['Nothing found: try another term once, or list the folder with listFiles. If that finds nothing either, the file is not here: say so and stop searching.'], $agentDriveFindAnswer->guidanceLines);
        self::assertSame([], $agentDriveFindAnswer->lines, 'an answer without hits holds no text the screening could read as an instruction');

        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $agentDriveMCPPackage->addActionLinesForTest($agentDriveFindAnswer, $agentDriveStoresService, 'Gehaltsliste');
        self::assertSame(['Nothing found: try another term once, or list the folder with listFiles. If that finds nothing either, the file is not here: say so and stop searching.'], $agentDriveFindAnswer->guidanceLines, 'one word: no one-word hint');

        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $agentDriveMCPPackage->addActionLinesForTest($agentDriveFindAnswer, $agentDriveStoresService, 'Gehaltsliste 2026');
        self::assertSame(['Nothing found: no file holds all these words. Search again ONCE with ONE word (the most telling one), or list the folder with listFiles. If that finds nothing either, the file is not here: say so and stop searching.'], $agentDriveFindAnswer->guidanceLines, 'several words: one-word hint with a stop');

        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $agentDriveFindAnswer->continuation = 'more';
        $agentDriveMCPPackage->addActionLinesForTest($agentDriveFindAnswer, $agentDriveStoresService);
        self::assertSame(['More hits exist: pass the continuation only if these are not enough.'], $agentDriveFindAnswer->guidanceLines);
    }

    public function testAFolderHitIsListedWithTheMountsTheCallResolvedNotWithASecondResolution(): void
    {
        $inMemoryAgentDriveStore = new InMemoryAgentDriveStore();
        $inMemoryAgentDriveStore->referencesByPath = ['reports' => 'drive/9', 'reports/Plan.md' => 'drive/1'];
        $inMemoryAgentDriveStore->folderPaths = ['reports'];
        $agentDriveStoresService = new class () extends AgentDriveStoresService {
            public int $mountResolutionCount = 0;

            public function findMountsOfCall(AgentToolCallProvenance $callProvenance): AgentDriveMounts
            {
                $this->mountResolutionCount++;
                return parent::findMountsOfCall($callProvenance);
            }
        };
        $agentDriveStoresService->setAgentDriveStores([$inMemoryAgentDriveStore]);
        $agentDriveMCPPackage = new class () extends AgentFilesMCPPackage {
            public function addActionLinesOfCallForTest(AgentDriveFindAnswer $agentDriveFindAnswer, AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance, ?AgentToolCallProvenance $resolvedCallProvenance): void
            {
                if ($resolvedCallProvenance !== null) {
                    $this->findCallProvenance = $resolvedCallProvenance;
                    $this->mountsOfFindCall = $agentDriveStoresService->findMountsOfCall($resolvedCallProvenance);
                }
                $this->addActionLines($agentDriveFindAnswer, new AgentDriveFilesFindRequestDto(), $agentDriveStoresService, new AgentDocumentTextExtractionService(), $callProvenance);
            }
        };
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);

        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $folderHit = $this->buildHit('reports', 'drive/9', true);
        $agentDriveFindAnswer->hits->add($folderHit);
        $agentDriveMCPPackage->addActionLinesOfCallForTest($agentDriveFindAnswer, $agentDriveStoresService, $callProvenance, $callProvenance);
        self::assertSame(1, $agentDriveStoresService->mountResolutionCount, 'the folder hit is listed with the mounts of the call: no second resolution of every store');
        self::assertStringContainsString('Inside reports/: Plan.md drive/1', implode("\n", $agentDriveFindAnswer->lines));

        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $folderHit = $this->buildHit('reports', 'drive/9', true);
        $agentDriveFindAnswer->hits->add($folderHit);
        $agentDriveMCPPackage->addActionLinesOfCallForTest($agentDriveFindAnswer, $agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), null);
        self::assertSame(2, $agentDriveStoresService->mountResolutionCount, 'another call resolves its own mounts');
    }

    public function testTheGuidanceIsThePlatformNoteAndNeverPartOfTheScreenedResult(): void
    {
        $agentDriveFindMcpResponseDto = new AgentDriveFindMcpResponseDto();
        $agentDriveFindMcpResponseDto->continuation = 'next-page';
        $agentDriveFindMcpResponseDto->setGuidanceLines(['Nothing found: try another term once.', ' ']);

        self::assertSame("(nothing found)\ncontinuation: next-page", $agentDriveFindMcpResponseDto->toLlmMarkdown());
        self::assertSame("Nothing found: try another term once.\n" . AgentDriveFindMcpResponseDto::MORE_HITS_GUIDANCE_LINE . "\n" . AgentDriveFindMcpResponseDto::COUNT_HITS_GUIDANCE_LINE, $agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
        self::assertNull((new AgentDriveFindMcpResponseDto())->buildPlatformNoteForModel());

        // with the block, the block pages itself: one call, the continuation only for an answer in words
        $agentDriveFindMcpResponseDto->fileSearchResultsWidget = '{"type":"FileSearchResults"}';
        self::assertStringContainsString(AgentDriveFindMcpResponseDto::MORE_HITS_WITH_BLOCK_GUIDANCE_LINE, (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
        self::assertStringNotContainsString(AgentDriveFindMcpResponseDto::MORE_HITS_GUIDANCE_LINE, (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
    }

    public function testAWordNamingOneMountBecomesWhereToSearch(): void
    {
        $agentDriveMounts = new \DDD\Domain\AI\Entities\Drives\AgentDriveMounts();
        foreach ([['Vertrieb', 'Test-Postfach · Vertrieb'], ['Marketing', 'Test-Postfach · Marketing']] as [$mountName, $title]) {
            $agentDriveMount = new \DDD\Domain\AI\Entities\Drives\AgentDriveMount();
            $agentDriveMount->storeName = 'cloudDrive';
            $agentDriveMount->mountName = $mountName;
            $agentDriveMount->title = $title;
            $agentDriveMounts->add($agentDriveMount);
        }
        $agentDriveFindPlace = AgentFilesMCPPackage::findPlaceInQuery('Preisblatt 2027 vertrieb', $agentDriveMounts);
        self::assertSame('Preisblatt 2027', $agentDriveFindPlace?->query);
        self::assertSame('drivespaces/Vertrieb', $agentDriveFindPlace?->inArgument);
        self::assertNull(AgentFilesMCPPackage::findPlaceInQuery('Preisblatt', $agentDriveMounts), 'a single word stays a word');
        self::assertNull(AgentFilesMCPPackage::findPlaceInQuery('Preisblatt Einkauf', $agentDriveMounts));
    }

    public function testTheOwnDrivesTitleIsAPlaceToo(): void
    {
        $agentDriveMounts = new \DDD\Domain\AI\Entities\Drives\AgentDriveMounts();
        $ownDrive = new \DDD\Domain\AI\Entities\Drives\AgentDriveMount();
        $ownDrive->storeName = 'cloudDrive';
        $ownDrive->isOwnDrive = true;
        $ownDrive->title = 'Admin-Team';
        $agentDriveMounts->add($ownDrive);
        $library = new \DDD\Domain\AI\Entities\Drives\AgentDriveMount();
        $library->storeName = 'cloudDrive';
        $library->mountName = 'library';
        $library->title = 'Library';
        $agentDriveMounts->add($library);

        $agentDriveFindPlace = AgentFilesMCPPackage::findPlaceInQuery('JSON admin-team', $agentDriveMounts);
        self::assertSame('JSON', $agentDriveFindPlace?->query);
        self::assertSame('drivespaces/Admin-Team', $agentDriveFindPlace?->inArgument);
        self::assertStringContainsString('listFiles {"path": "drivespaces/Admin-Team"}', (string)AgentFilesMCPPackage::buildMountNameHint('Admin-Team', $agentDriveMounts));
    }

    protected function buildHit(string $path, string $reference, bool $isFolder): AgentDriveFile
    {
        $agentDriveFile = new AgentDriveFile();
        $agentDriveFile->storeName = InMemoryAgentDriveStore::STORE_NAME;
        $agentDriveFile->path = $path;
        $agentDriveFile->name = basename($path);
        $agentDriveFile->reference = $reference;
        $agentDriveFile->isFolder = $isFolder;
        return $agentDriveFile;
    }

    public function testManyFilesOfAConnectedDriveGoToOneReadDocumentsCallNotToTheSandbox(): void
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveStores([new InMemoryAgentDriveStore()]);
        $agentDriveStoresService->setAgentDriveReferenceResolvers([new class () implements AgentDriveReferenceResolver, AgentConnectionItemReferenceResolver {
            public function getReferencePrefix(): string
            {
                return 'external/';
            }

            public function findMountOfReference(AgentDriveMounts $agentDriveMounts, int $itemId): ?AgentDriveMount
            {
                return null;
            }

            public function resolveConnectionItemReference(string $reference, AgentToolCallProvenance $callProvenance): ?AgentConnectionItemReference
            {
                return null;
            }
        }]);
        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        for ($invoiceNumber = 1; $invoiceNumber <= 5; $invoiceNumber++) {
            $fileHit = $this->buildHit('drivespaces/Vertrieb/Rechnungen 2026/R-0' . $invoiceNumber . '.pdf', 'external/2' . $invoiceNumber, false);
            $agentDriveFindAnswer->hits->add($fileHit);
        }
        $agentDriveMCPPackage = new class () extends AgentFilesMCPPackage {
            public int $maxDocumentsPerRead = 3;

            public function addActionLinesForTest(AgentDriveFindAnswer $agentDriveFindAnswer, AgentDriveStoresService $agentDriveStoresService): void
            {
                $this->addActionLines($agentDriveFindAnswer, new AgentDriveFilesFindRequestDto(), $agentDriveStoresService, new AgentDocumentTextExtractionService(), AgentToolCallProvenance::forEvalHarness(null));
            }

            protected function readDocumentSettings(): AgentDocumentSettings
            {
                return AgentDocumentSettings::fromConfigNode(['maxDocumentsPerRead' => $this->maxDocumentsPerRead]);
            }
        };

        $agentDriveMCPPackage->addActionLinesForTest($agentDriveFindAnswer, $agentDriveStoresService);
        $answerText = implode("\n", [...$agentDriveFindAnswer->lines, ...$agentDriveFindAnswer->guidanceLines]);

        self::assertStringNotContainsString('Agent.Sandbox.Shell', $answerText, 'the sandbox does not reach a connected drive');
        self::assertStringNotContainsString('drive get', $answerText);
        self::assertStringContainsString('Computing over these 5 .pdf files of a connected drive (sums, counts, fields): ONE readDocuments {"paths": ["external/21","external/22","external/23"]} and the rest in further calls of up to 3, never readDocument per file', $answerText);

        $ownDriveHits = new AgentDriveFiles();
        for ($invoiceNumber = 1; $invoiceNumber <= 4; $invoiceNumber++) {
            $ownDriveHit = $this->buildHit('invoices/R' . $invoiceNumber . '.pdf', 'drive/3' . $invoiceNumber, false);
            $ownDriveHits->add($ownDriveHit);
        }
        self::assertStringStartsWith('Computing over these 4 .pdf files (sums, counts, fields): Agent.Sandbox.Shell', (string)AgentFilesMCPPackage::buildSandboxHint($ownDriveHits), 'own-drive files still go to the sandbox');
    }

    public function testPicturesOfAConnectedDriveGoToViewImagesAndCopyFilesAndEditFilesAreCountedApart(): void
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveStores([new InMemoryAgentDriveStore()]);
        $agentDriveStoresService->setAgentDriveReferenceResolvers([new class () implements AgentDriveReferenceResolver, AgentConnectionItemReferenceResolver {
            public function getReferencePrefix(): string
            {
                return 'external/';
            }

            public function findMountOfReference(AgentDriveMounts $agentDriveMounts, int $itemId): ?AgentDriveMount
            {
                return null;
            }

            public function resolveConnectionItemReference(string $reference, AgentToolCallProvenance $callProvenance): ?AgentConnectionItemReference
            {
                return null;
            }
        }]);
        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $photoHit = $this->buildHit('drivespaces/Fotos/Team-Event/IMG_0001.HEIC', 'external/31', false);
        $photoHit->contentType = 'image/heic';
        $agentDriveFindAnswer->hits->add($photoHit);
        for ($editFileNumber = 1; $editFileNumber <= 6; $editFileNumber++) {
            $editFileHit = $this->buildHit('drivespaces/Fotos/Team-Event/IMG_000' . $editFileNumber . '.xmp', 'external/4' . $editFileNumber, false);
            $agentDriveFindAnswer->hits->add($editFileHit);
        }
        $appleEditFileHit = $this->buildHit('drivespaces/Fotos/Team-Event/IMG_0001.AAE', 'external/51', false);
        $agentDriveFindAnswer->hits->add($appleEditFileHit);
        $agentDriveMCPPackage = new class () extends AgentFilesMCPPackage {
            public function addActionLinesForTest(AgentDriveFindAnswer $agentDriveFindAnswer, AgentDriveStoresService $agentDriveStoresService): void
            {
                $this->addActionLines($agentDriveFindAnswer, new AgentDriveFilesFindRequestDto(), $agentDriveStoresService, new AgentDocumentTextExtractionService(), AgentToolCallProvenance::forEvalHarness(null));
            }
        };

        $agentDriveMCPPackage->addActionLinesForTest($agentDriveFindAnswer, $agentDriveStoresService);
        $guidanceText = implode("\n", $agentDriveFindAnswer->guidanceLines);

        self::assertContains('Among the hits: only 1 picture(s) here; 7 further file(s) .xmp, .aae are edit files of photo apps, not photos.', $agentDriveFindAnswer->notes);
        self::assertStringContainsString('These 1 picture(s) of a connected drive: look at them with viewImages {"files": ["external/31"]}', $guidanceText);
        self::assertStringContainsString('copyFiles {"paths": ["external/31"], "to": "inbox/<task>"}, then use the copies\' paths', $guidanceText);
        self::assertStringNotContainsString('readDocuments', $guidanceText, 'edit files are no documents to compute over');
    }

    public function testAListOfEditFilesOnlySaysThatItHoldsNoPictures(): void
    {
        $editFiles = new AgentDriveFiles();
        $firstEditFile = $this->buildHit('Team-Event/IMG_0001.xmp', 'external/41', false);
        $secondEditFile = $this->buildHit('Team-Event/IMG_0002.XMP', 'external/42', false);
        $yearFolder = $this->buildHit('Team-Event/2026', 'external/43', true);
        $editFiles->add($firstEditFile, $secondEditFile, $yearFolder);

        self::assertSame('No pictures here: the 2 file(s) .xmp are edit files of photo apps, not photos.', AgentPictureFileKinds::buildPictureCountLine($editFiles));
        $photos = new AgentDriveFiles();
        $photo = $this->buildHit('Team-Event/IMG_0001.jpg', 'external/44', false);
        $photos->add($photo);
        self::assertNull(AgentPictureFileKinds::buildPictureCountLine($photos), 'nothing to say without edit files');
        self::assertFalse(AgentPictureFileKinds::isPictureFile('IMG_0001.xmp', 'image/jpeg'), 'an edit file is never a picture, whatever its type says');
        self::assertTrue(AgentPictureFileKinds::isPictureFile('IMG_0001', 'image/heic'));
    }

    public function testAQueryThatNamesAMountPointsToListingIt(): void
    {
        $agentDriveMounts = new \DDD\Domain\AI\Entities\Drives\AgentDriveMounts();
        foreach ([['Vertrieb', 'Test-Postfach · Vertrieb'], ['Marketing', 'Test-Postfach · Marketing']] as [$mountName, $title]) {
            $agentDriveMount = new \DDD\Domain\AI\Entities\Drives\AgentDriveMount();
            $agentDriveMount->storeName = 'cloudDrive';
            $agentDriveMount->mountName = $mountName;
            $agentDriveMount->title = $title;
            $agentDriveMounts->add($agentDriveMount);
        }
        self::assertSame(
            'drivespaces/Vertrieb is a mounted drive, not a file or folder in one: list it with listFiles {"path": "drivespaces/Vertrieb"}.',
            AgentFilesMCPPackage::buildMountNameHint('vertrieb', $agentDriveMounts)
        );
        self::assertNull(AgentFilesMCPPackage::buildMountNameHint('Preisblatt', $agentDriveMounts), 'a word of a file names no mount');
        self::assertNull(AgentFilesMCPPackage::buildMountNameHint('Vertrieb Preisblatt', $agentDriveMounts), 'only a query that is the name of a mount');
        $agentDrivePlaceLines = new \DDD\Domain\AI\Entities\Drives\AgentDrivePlaceLines();
        $agentDrivePlaceLine = \DDD\Domain\AI\Entities\Drives\AgentDrivePlaceLine::of('drivespaces/Vertrieb', 'drivespaces/Vertrieb · Google Drive "Vertrieb" · connection Test-Postfach · account owner@example.invalid');
        $agentDrivePlaceLines->add($agentDrivePlaceLine);
        self::assertSame(
            'drivespaces/Vertrieb is a mounted drive, not a file or folder in one (drivespaces/Vertrieb · Google Drive "Vertrieb" · connection Test-Postfach · account owner@example.invalid): list it with listFiles {"path": "drivespaces/Vertrieb"}.',
            AgentFilesMCPPackage::buildMountNameHint('Vertrieb', $agentDriveMounts, $agentDrivePlaceLines),
            'the identity line of the search names drive, connection and account'
        );
    }

    public function testTheNextStepsGoBySheetsPicturesAndDocuments(): void
    {
        $fileHits = new \DDD\Domain\AI\Entities\Drives\AgentDriveFiles();
        foreach ([['Pipeline', 'external/18', AgentFilesMCPPackage::CONTENT_TYPE_GOOGLE_SHEET], ['Logo.png', 'external/22', 'image/png'], ['Plan.pdf', 'external/20', 'application/pdf']] as [$name, $reference, $contentType]) {
            $fileHit = $this->buildHit($name, $reference, false);
            $fileHit->contentType = $contentType;
            $fileHits->add($fileHit);
        }
        $lines = AgentFilesMCPPackage::buildNextStepLines($fileHits);
        self::assertSame('Next, in ONE round: readDocument per file (external/20) as parallel calls.', $lines[0]);
        self::assertStringStartsWith('Google Sheets (external/18): their figures and rows with describeSpreadsheet', $lines[1]);
        self::assertStringContainsString('readSheetRange {"itemId": "external/18", "range": …}', $lines[1], 'the sheet call names the reference that resolves the connection');
        self::assertStringStartsWith('Pictures (external/22): into a document or deck: copyFiles into the workspace', $lines[2]);
        self::assertSame('To show them: showFiles {"paths": ["external/18","external/22","external/20"]}.', $lines[3]);
    }
}
