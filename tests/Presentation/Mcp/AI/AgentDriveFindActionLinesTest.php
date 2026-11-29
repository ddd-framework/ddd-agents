<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer;
use DDD\Domain\AI\Services\Documents\AgentDocumentTextExtractionService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesFindRequestDto;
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
            public function addActionLinesForTest(AgentDriveFindAnswer $agentDriveFindAnswer, AgentDriveStoresService $agentDriveStoresService): void
            {
                $this->addActionLines($agentDriveFindAnswer, new AgentDriveFilesFindRequestDto(), $agentDriveStoresService, new AgentDocumentTextExtractionService(), AgentToolCallProvenance::forEvalHarness(null));
            }
        };
        $agentDriveMCPPackage->addActionLinesForTest($agentDriveFindAnswer, $agentDriveStoresService);
        $answerText = implode("\n", $agentDriveFindAnswer->lines);

        self::assertStringContainsString('Inside reports/: Plan.md drive/1 · Q1.pdf drive/2', $answerText, 'no listFiles needed after a folder hit');
        self::assertStringContainsString('Next, in ONE round: readDocument per file (drive/21, drive/22, drive/23, drive/24)', $answerText);
        self::assertStringContainsString('showFiles {"paths": ["drive/21","drive/22","drive/23","drive/24"]}', $answerText);
        self::assertStringContainsString('Computing over these 4 .pdf files (sums, counts, fields): Agent.Sandbox.Shell with `drive get <path>`', $answerText);
        self::assertSame('No further hits: act on these; search again only with another term.', end($agentDriveFindAnswer->lines));

        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $agentDriveMCPPackage->addActionLinesForTest($agentDriveFindAnswer, $agentDriveStoresService);
        self::assertSame(['Nothing found: try another term once, or list the folder with listFiles.'], $agentDriveFindAnswer->lines);

        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $agentDriveFindAnswer->continuation = 'more';
        $agentDriveMCPPackage->addActionLinesForTest($agentDriveFindAnswer, $agentDriveStoresService);
        self::assertSame(['More hits exist: pass the continuation only if these are not enough.'], $agentDriveFindAnswer->lines);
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
}
