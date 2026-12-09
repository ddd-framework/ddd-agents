<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Storage;

use DDD\Domain\AI\Services\Storage\AgentStorageFactsService;
use DDD\Presentation\Mcp\Client\Agents\AgentStorageMCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolParallelSafe;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * The agent's knowledge of its own storage comes from the packages' live facts: the places of every provider in order,
 * a place that names the drive path its files live in takes that drive place's lifetime (the browser's web root below
 * `.agent/`, a sandbox zone of a drive workspace), the longest drive prefix decides a stored folder's sentence, and
 * `describeStorage` is a read that lists the places and the rules for work over many files.
 */
class AgentStorageFactsServiceTest extends UnitTestCase
{
    public function testThePlacesOfEveryProviderAreListedAndADerivedPlaceTakesTheDrivesLifetime(): void
    {
        $agentStorageFactsService = $this->buildServiceWithDriveSandboxAndBrowser('.agent/web/', 30);
        $agentStoragePlaces = $agentStorageFactsService->findStoragePlaces();

        self::assertSame(5, $agentStoragePlaces->count());
        $webPlace = $agentStoragePlaces->findPlaceOfDrivePath('.agent/web/acme.de/logo.png');
        self::assertSame('Web downloads', $webPlace->system, 'the longest prefix wins over the drive\'s .agent/');
        self::assertSame(30, $webPlace->lifetimeDays);
        self::assertSame('30 days after its last change', $webPlace->lifetime);
        self::assertTrue($webPlace->isHidden);
        self::assertTrue($webPlace->isScanned);
        self::assertSame('the drive\'s maintenance', $webPlace->cleanedUpBy);

        $outPlace = $agentStoragePlaces->findPlaceOfDrivePath('out/report.xlsx');
        self::assertSame('Sandbox', $outPlace->system);
        self::assertNull($outPlace->lifetimeDays, 'out/ of a drive workspace is a normal drive folder');
        self::assertSame('until someone deletes it', $outPlace->lifetime);

        self::assertSame('Own drive', $agentStoragePlaces->findPlaceOfDrivePath('reports/2026.pdf')->system, 'any other path: the drive\'s normal folders');
        self::assertSame('Own drive', $agentStoragePlaces->findPlaceOfDrivePath('/workspace/.agentx/a.txt')->system, '.agent/ covers .agent only');
        self::assertSame('.agent/', $agentStoragePlaces->findPlaceOfDrivePath('.agent')->location);
    }

    public function testAStoredFolderNamesItsLifetimeAndAWebRootOfANormalFolderStaysUntilDeleted(): void
    {
        self::assertSame(
            'Stored under .agent/web/acme.de/: lives 30 days after its last change, hidden from people\'s file lists, cleaned up by the drive\'s maintenance.',
            $this->buildServiceWithDriveSandboxAndBrowser('.agent/web/', 30)->describeStoredUnder('.agent/web/acme.de')
        );
        self::assertSame(
            'Stored under web/acme.de/: lives until someone deletes it.',
            $this->buildServiceWithDriveSandboxAndBrowser('web/', 30)->describeStoredUnder('web/acme.de/')
        );
        self::assertSame(
            'Stored under .agent/web/acme.de/: lives until someone deletes it, hidden from people\'s file lists.',
            $this->buildServiceWithDriveSandboxAndBrowser('.agent/web/', null)->describeStoredUnder('.agent/web/acme.de'),
            'a system folder without expiry: kept, and the sentence names no cleanup'
        );
    }

    public function testADerivedPlaceNoDrivePlaceCoversSaysSoAndNoProviderMeansNothingIsKept(): void
    {
        $agentStorageFactsService = new AgentStorageFactsService();
        $agentStorageFactsService->setAgentStorageFactsProviders([new StorageFactsProviderDouble([
            ['system' => 'Web downloads', 'location' => 'web/<domain>/', 'drivePathPrefix' => 'web/', 'lifetimeFromDrivePath' => 'web/'],
        ])]);
        self::assertSame('as its folder web/ of the own drive (no drive states it here)', $agentStorageFactsService->findStoragePlaces()->first()->lifetime);

        $emptyAgentStorageFactsService = new AgentStorageFactsService();
        self::assertFalse($emptyAgentStorageFactsService->hasProviders());
        self::assertSame('No tool of this installation keeps files.', $emptyAgentStorageFactsService->buildStorageDescription());
        self::assertNull($emptyAgentStorageFactsService->describeStoredUnder('web/acme.de'));
    }

    public function testTheDescriptionListsThePlacesBySystemAndTheRulesForBulkWork(): void
    {
        $description = $this->buildServiceWithDriveSandboxAndBrowser('.agent/web/', 30)->buildStorageDescription();
        self::assertStringContainsString("## Own drive\n- **own drive** (Own drive): files the owner sees — lives until someone deletes it; malware-scanned.", $description);
        self::assertStringContainsString('- **.agent/** (Own drive): hidden material — lives 30 days after its last change; malware-scanned; hidden from people\'s file lists; cleaned up by the drive\'s maintenance.', $description);
        self::assertStringContainsString("## Planning work over many files\n- Before a task over many items", $description);
        self::assertStringContainsString('never a whole page or site to get one file', $description);
        self::assertLessThan(strpos($description, '## Sandbox'), strpos($description, '## Own drive'), 'the systems in the order the providers named them');
    }

    public function testDescribeStorageIsAParallelSafeReadOfItsOwnPackage(): void
    {
        self::assertSame('agent.storage', AgentStorageMCPPackage::$name);
        $describeStorageMethod = new ReflectionMethod(AgentStorageMCPPackage::class, 'describeStorage');
        self::assertNotSame([], $describeStorageMethod->getAttributes(MCPTool::class));
        self::assertSame(MCPToolEffect::READ, $describeStorageMethod->getAttributes(MCPToolEffect::class)[0]->newInstance()->effect);
        self::assertNotSame([], $describeStorageMethod->getAttributes(MCPToolParallelSafe::class));
    }

    protected function buildServiceWithDriveSandboxAndBrowser(string $webRootFolder, ?int $agentFolderExpiryDays): AgentStorageFactsService
    {
        $agentStorageFactsService = new AgentStorageFactsService();
        $agentStorageFactsService->setAgentStorageFactsProviders([
            new StorageFactsProviderDouble([
                ['system' => 'Own drive', 'location' => 'own drive', 'holds' => 'files the owner sees', 'drivePathPrefix' => '', 'lifetime' => 'until someone deletes it', 'isScanned' => true],
                [
                    'system' => 'Own drive', 'location' => '.agent/', 'holds' => 'hidden material', 'drivePathPrefix' => '.agent/', 'isHidden' => true, 'isScanned' => true,
                    'lifetimeDays' => $agentFolderExpiryDays,
                    'lifetime' => $agentFolderExpiryDays !== null ? $agentFolderExpiryDays . ' days after its last change' : 'until someone deletes it',
                    'cleanedUpBy' => $agentFolderExpiryDays !== null ? 'the drive\'s maintenance' : 'nobody',
                ],
                ['system' => 'Own drive', 'location' => 'work/', 'holds' => 'scratch', 'drivePathPrefix' => 'work/', 'isHidden' => true, 'isScanned' => false, 'lifetimeDays' => 7, 'lifetime' => '7 days after its last change', 'cleanedUpBy' => 'the drive\'s maintenance'],
            ]),
            new StorageFactsProviderDouble([
                ['system' => 'Sandbox', 'location' => 'out/', 'holds' => 'results', 'drivePathPrefix' => 'out/', 'lifetimeFromDrivePath' => 'out/'],
            ]),
            new StorageFactsProviderDouble([
                ['system' => 'Web downloads', 'location' => $webRootFolder . '<domain>/', 'holds' => 'files of sites', 'drivePathPrefix' => $webRootFolder, 'lifetimeFromDrivePath' => $webRootFolder],
            ]),
        ]);
        return $agentStorageFactsService;
    }
}
