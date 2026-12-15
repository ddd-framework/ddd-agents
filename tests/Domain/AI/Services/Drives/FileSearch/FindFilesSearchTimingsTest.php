<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\FileSearch;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer;
use DDD\Domain\AI\Services\Documents\AgentDocumentTextExtractionService;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesFindRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * Where the time of a `findFiles` call goes: the call's stages and the stores' own stages per place, kept with the
 * call; a read only a person's screen shows (the file search widget) tells the store so and asks no first page.
 */
class FindFilesSearchTimingsTest extends IntegrationTestCase
{
    protected StageReportingAgentDriveFileFinder $stageReportingAgentDriveFileFinder;

    protected AgentDriveStoresService $agentDriveStoresService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stageReportingAgentDriveFileFinder = new StageReportingAgentDriveFileFinder();
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([new InMemoryAgentDriveStore()]);
        $this->agentDriveStoresService->setAgentDriveFileFinders([$this->stageReportingAgentDriveFileFinder]);
        $this->replaceService(AgentDriveStoresService::class, $this->agentDriveStoresService);
    }

    public function testTheCallKeepsItsStagesAndTheStoresStagesPerPlace(): void
    {
        $findRequestDto = new AgentDriveFilesFindRequestDto();
        $findRequestDto->query = 'report';
        $findRequestDto->sources = ['own'];
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $callProvenance->toolCallId = 'call_find_1';

        $agentDriveFindMcpResponseDto = (new AgentFilesMCPPackage())->findFiles($findRequestDto, $this->agentDriveStoresService, new AgentDriveFindService(), new AgentDocumentTextExtractionService(), $callProvenance);

        $searchTimings = (string)$agentDriveFindMcpResponseDto->fileSearch?->searchTimings;
        $stageNames = array_map(static fn (string $searchTiming): string => explode(';', $searchTiming)[0], explode(', ', $searchTimings));
        self::assertSame(['mounts', 'places', 'search', 'search-places', 'search-place1-search', 'search-place1-rerank', 'search-place2-search', 'search-place2-rerank', 'search-shortContinuations', 'actionLines', 'skippedDrives', 'fileSearch', 'total'], $stageNames, $searchTimings);
        self::assertStringContainsString('search-place1-search;dur=40', $searchTimings, 'a store\'s stage as it measured it');
        self::assertFalse($this->stageReportingAgentDriveFileFinder->askedRequests[0]->isReadByPersonOnly, 'a model reads the agent\'s call');
    }

    public function testAReadOnlyAPersonsScreenShowsTellsTheStoreAndAsksNoFirstPage(): void
    {
        $this->stageReportingAgentDriveFileFinder->hitCount = 1;
        $findRequestDto = new AgentDriveFilesFindRequestDto();
        $findRequestDto->query = 'report';
        $findRequestDto->spaces = ['own'];
        $callProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent();
        $callProvenance->isReadByPersonOnly = true;
        $agentFilesMCPPackage = new FirstPageCountingAgentFilesMCPPackage();

        $agentFilesMCPPackage->findFiles($findRequestDto, $this->agentDriveStoresService, new AgentDriveFindService(), new AgentDocumentTextExtractionService(), $callProvenance);

        self::assertTrue($this->stageReportingAgentDriveFileFinder->askedRequests[0]->isReadByPersonOnly, 'the store leaves out the work only a model needs');
        self::assertSame(0, $agentFilesMCPPackage->firstPageReadCount, 'no first page of the single hit: no model reads it');

        $agentFindRequestDto = new AgentDriveFilesFindRequestDto();
        $agentFindRequestDto->query = 'report';
        $agentFindRequestDto->spaces = ['own'];
        $agentFilesMCPPackage->findFiles($agentFindRequestDto, $this->agentDriveStoresService, new AgentDriveFindService(), new AgentDocumentTextExtractionService(), AgentToolCallProvenance::forEvalHarness(null));
        self::assertSame(1, $agentFilesMCPPackage->firstPageReadCount, 'the agent\'s call keeps the first page of its single hit');
    }

    public function testStagesAddUpInOrder(): void
    {
        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $agentDriveFindAnswer->addSearchTimingMilliseconds('mounts', 12);
        $agentDriveFindAnswer->addStoreSearchTimings('place1-', 'search;dur=1003, files;dur=180');
        $agentDriveFindAnswer->addStoreSearchTimings('place2-', null);

        self::assertSame('mounts;dur=12, place1-search;dur=1003, place1-files;dur=180', $agentDriveFindAnswer->searchTimings);
    }
}
