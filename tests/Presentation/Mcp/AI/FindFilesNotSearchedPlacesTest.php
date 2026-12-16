<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Documents\AgentDocumentTextExtractionService;
use DDD\Domain\AI\Services\Drives\AgentDriveFileFinder;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFindMcpResponseDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesFindRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * A `findFiles` call narrowed by `sources` names the mounted places it left out: with no hit the platform note asks to
 * search every place before telling the owner nothing was found (the owner said "im Drive" and meant the connected
 * Google Drive, the agent searched `own` only); with hits it asks to say which places were searched. A search over
 * every place names nothing.
 */
class FindFilesNotSearchedPlacesTest extends IntegrationTestCase
{
    protected AgentDriveStoresService $agentDriveStoresService;

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([new class () extends InMemoryAgentDriveStore {
            public function findMountsOfCall(AgentToolCallProvenance $callProvenance): AgentDriveMounts
            {
                $agentDriveMounts = parent::findMountsOfCall($callProvenance);
                $googleDrive = new AgentDriveMount();
                $googleDrive->storeName = InMemoryAgentDriveStore::STORE_NAME;
                $googleDrive->mountName = 'google-drive';
                $googleDrive->title = 'Google Drive';
                $googleDrive->isConnectedDrive = true;
                $googleDrive->connectionProvider = 'google';
                $agentDriveMounts->add($googleDrive);
                return $agentDriveMounts;
            }
        }]);
        $this->agentDriveStoresService->setAgentDriveFileFinders([new class () implements AgentDriveFileFinder {
            public function getStoreName(): string
            {
                return InMemoryAgentDriveStore::STORE_NAME;
            }

            public function searchesMount(AgentDriveMount $agentDriveMount): bool
            {
                return true;
            }

            public function findFiles(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): AgentDriveFindResult
            {
                $agentDriveFindResult = new AgentDriveFindResult();
                $hitCount = match (true) {
                    $agentDriveMount->isConnectedDrive => 3,
                    $agentDriveFindRequest->query === 'Zertifikat' => 0,
                    default => 1,
                };
                for ($hitIndex = 0; $hitIndex < $hitCount; $hitIndex++) {
                    $agentDriveFile = new AgentDriveFile();
                    $agentDriveFile->path = $agentDriveMount->getPathPrefix() . 'certificate-' . $hitIndex . '.pdf';
                    $agentDriveFile->reference = 'external/' . $agentDriveMount->mountName . '-' . $hitIndex;
                    $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
                }
                return $agentDriveFindResult;
            }
        }]);
        $this->replaceService(AgentDriveStoresService::class, $this->agentDriveStoresService);
    }

    public function testARestrictedSearchWithoutHitsNamesTheMountedPlacesItLeftOut(): void
    {
        $agentDriveFindMcpResponseDto = $this->findFiles('Zertifikat', ['own']);

        self::assertStringContainsString('Place 1 of 1: our drive · 0 hits, no more', $agentDriveFindMcpResponseDto->toLlmMarkdown());
        self::assertStringContainsString('Not searched (left out by `sources`/`spaces`): Google Drive (drivespaces/google-drive).', $agentDriveFindMcpResponseDto->toLlmMarkdown(), 'the fact in the result');
        self::assertStringContainsString(AgentDriveFindService::NOT_SEARCHED_NOTHING_FOUND_GUIDANCE_LINE, (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel(), 'the advice in the platform note');
        self::assertStringNotContainsString('Search every place', $agentDriveFindMcpResponseDto->toLlmMarkdown(), 'advice never in the screened result');
    }

    public function testARestrictedSearchWithHitsNamesThePlacesLeftOutWithTheSofterNote(): void
    {
        $agentDriveFindMcpResponseDto = $this->findFiles('Plan', ['own']);

        self::assertStringContainsString('Not searched (left out by `sources`/`spaces`): Google Drive (drivespaces/google-drive).', $agentDriveFindMcpResponseDto->toLlmMarkdown());
        self::assertStringContainsString(AgentDriveFindService::NOT_SEARCHED_WITH_HITS_GUIDANCE_LINE, (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
        self::assertStringNotContainsString(AgentDriveFindService::NOT_SEARCHED_NOTHING_FOUND_GUIDANCE_LINE, (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
    }

    public function testOnlyGoogleNamesOurDriveAsNotSearched(): void
    {
        $agentDriveFindMcpResponseDto = $this->findFiles('Zertifikat', ['google']);

        self::assertStringContainsString('Not searched (left out by `sources`/`spaces`): our drive.', $agentDriveFindMcpResponseDto->toLlmMarkdown(), 'the own drive and the library are one place');
    }

    public function testASearchOverEveryPlaceNamesNoPlaceAsNotSearched(): void
    {
        foreach ([[], ['all']] as $sources) {
            $agentDriveFindMcpResponseDto = $this->findFiles('Zertifikat', $sources);

            self::assertStringContainsString('google-drive', $agentDriveFindMcpResponseDto->toLlmMarkdown(), 'the connected drive was searched');
            self::assertStringNotContainsString('Not searched (left out', $agentDriveFindMcpResponseDto->toLlmMarkdown(), json_encode($sources));
            self::assertStringNotContainsString(AgentDriveFindService::NOT_SEARCHED_NOTHING_FOUND_GUIDANCE_LINE, (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
            self::assertStringNotContainsString(AgentDriveFindService::NOT_SEARCHED_WITH_HITS_GUIDANCE_LINE, (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
        }
    }

    /** @param string[] $sources */
    protected function findFiles(string $query, array $sources): AgentDriveFindMcpResponseDto
    {
        $findRequestDto = new AgentDriveFilesFindRequestDto();
        $findRequestDto->query = $query;
        $findRequestDto->sources = $sources !== [] ? $sources : null;
        return (new AgentFilesMCPPackage())->findFiles(
            $findRequestDto,
            $this->agentDriveStoresService,
            new AgentDriveFindService(),
            new AgentDocumentTextExtractionService(),
            AgentToolCallProvenance::forEvalHarness(null)
        );
    }
}
