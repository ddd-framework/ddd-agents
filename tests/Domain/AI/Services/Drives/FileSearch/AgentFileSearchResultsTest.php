<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\FileSearch;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\Bindings\ComposedViewBindableResultRecord;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\Bindings\ComposedViewToolCallResult;
use DDD\Domain\AI\Entities\Conversations\Widgets\FileSearchResultsConversationWidget;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer;
use DDD\Domain\AI\Entities\Drives\AgentDriveSearchedPlace;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedConnectionDrives;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedPlace;
use DDD\Domain\AI\Entities\Drives\AgentDriveTextRanges;
use DDD\Domain\AI\Entities\Drives\AgentFileSearchArguments;
use DDD\Domain\AI\Entities\Drives\AgentFileSearchResult;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFindMcpResponseDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The file search widget's reads: the `findFiles` call keeps its whole search with the call (places searched and
 * skipped, duration, time, the hits with their reasons) and names the ready block; the widget reads it under the
 * VIEWER's rights (a hit the viewer may not open is left out and counted) and "Search again" runs the same arguments
 * fresh.
 */
class AgentFileSearchResultsTest extends IntegrationTestCase
{
    protected InMemoryAgentDriveStore $inMemoryAgentDriveStore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inMemoryAgentDriveStore = new InMemoryAgentDriveStore();
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveStores([$this->inMemoryAgentDriveStore]);
        $this->replaceService(AgentDriveStoresService::class, $agentDriveStoresService);
    }

    public function testTheCallNamesTheReadyBlockAndKeepsTheWholeSearch(): void
    {
        $agentDriveFindMcpResponseDto = $this->buildFindResponse('call_find_1');

        $platformNote = (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel();
        self::assertStringContainsString('{"type":"FileSearchResults","query":"plan","hitsFromToolCallId":"call_find_1"}', $platformNote);
        self::assertStringContainsString('never list the hits again', $platformNote);
        self::assertStringNotContainsString('Plan.md', $agentDriveFindMcpResponseDto->buildPlatformNoteForModel() ?? '', 'the note names the block, not the hits');

        $fileSearch = $agentDriveFindMcpResponseDto->fileSearch;
        self::assertNotNull($fileSearch);
        self::assertSame(['own drive'], $fileSearch->searchedPlaces->getNames());
        self::assertSame(2, $fileSearch->skippedPlaces->count(), 'the place not mounted here and the refused connection');
        self::assertSame(AgentDriveSkippedPlace::REASON_KIND_NOT_MOUNTED, $fileSearch->skippedPlaces->first()->reasonKind);
        self::assertSame(37, $fileSearch->durationMilliseconds);
        self::assertSame(3, $fileSearch->belowCutCount);
    }

    public function testNoBlockWithoutHitsOrOutsideTheAgentLoop(): void
    {
        $agentDriveFindMcpResponseDto = new AgentDriveFindMcpResponseDto();
        $agentDriveFindMcpResponseDto->setFileSearch(new AgentFileSearchResult(), null);
        self::assertNull($agentDriveFindMcpResponseDto->fileSearchResultsWidget);
        self::assertNull($agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
    }

    public function testWhereNoBlockRendersTheNoteAsksForTheBestHitsInWords(): void
    {
        $agentDriveFindMcpResponseDto = $this->buildFindResponse('call_find_1', blockRenders: false);

        self::assertNull($agentDriveFindMcpResponseDto->fileSearchResultsWidget, 'no block on the phone line or in a chat app');
        self::assertNotNull($agentDriveFindMcpResponseDto->fileSearch, 'the search is still stored with the call');
        $platformNote = (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel();
        self::assertStringContainsString(AgentDriveFindMcpResponseDto::FILE_SEARCH_WITHOUT_WIDGET_GUIDANCE_LINE, $platformNote);
        self::assertStringNotContainsString('FileSearchResults', $platformNote);
    }

    public function testTheBlockIsWithheldOnThePhoneLineAndShownInTheChat(): void
    {
        $agentFilesMCPPackage = new class extends AgentFilesMCPPackage {
            public function isFileSearchBlockRenderedForCall(AgentToolCallProvenance $callProvenance): bool
            {
                return parent::isFileSearchBlockRenderedForCall($callProvenance);
            }
        };
        $conversationOnThePhone = new class extends AIConversation {
            public function isOwnerOnThePhoneLine(?array $messagesInContext = null): bool
            {
                return true;
            }
        };
        $conversationOnThePhone->id = 41;
        $callOnThePhone = new AgentToolCallProvenance();
        $callOnThePhone->conversation = $conversationOnThePhone;
        self::assertFalse($agentFilesMCPPackage->isFileSearchBlockRenderedForCall($callOnThePhone));

        $conversationInTheChat = new class extends AIConversation {
            public function isOwnerOnThePhoneLine(?array $messagesInContext = null): bool
            {
                return false;
            }
        };
        $callInTheChat = new AgentToolCallProvenance();
        $callInTheChat->conversation = $conversationInTheChat;
        self::assertTrue($agentFilesMCPPackage->isFileSearchBlockRenderedForCall($callInTheChat), 'a conversation without id answers in no chat thread');
    }

    public function testAHitTheViewerMayNotOpenIsLeftOutAndCountedAndTheFactsAreTheViewersOfNow(): void
    {
        $agentFileSearchResultsService = new StoredCallAgentFileSearchResultsService();
        $agentFileSearchResultsService->storedToolCallResultsByToolCallId['call_find_1'] = $this->storeAsTheExecutorDoes($this->buildFindResponse('call_find_1'), 'call_find_1');

        $viewerSearch = $agentFileSearchResultsService->findFileSearchResultOfToolCall($this->buildConversation(), 'call_find_1');

        self::assertSame(1, $viewerSearch->hits->count(), 'drive/9 is not readable for the viewer');
        self::assertSame(1, $viewerSearch->hiddenHitCount);
        $viewerHit = $viewerSearch->hits->first();
        self::assertSame('Plan.md', $viewerHit->name, 'the name the viewer\'s read answers now');
        self::assertNull($viewerHit->nameHighlights, 'marks of the old name are dropped');
        self::assertSame(AgentDriveFile::RANK_CLASS_PHRASE, $viewerHit->rankClass, 'the search\'s own fields stay');
        self::assertSame('the plan for spring', $viewerHit->matchedPassage);
        self::assertSame(4, $viewerHit->matchedPage);
        self::assertSame('own drive', $viewerSearch->searchedPlaces->first()->name);
        self::assertNotNull($viewerSearch->searchedAt);
    }

    public function testAViewerWhoMayOpenNothingSeesOnlyTheCount(): void
    {
        $this->inMemoryAgentDriveStore->referencesByPath = [];
        $agentFileSearchResultsService = new StoredCallAgentFileSearchResultsService();
        $agentFileSearchResultsService->storedToolCallResultsByToolCallId['call_find_1'] = $this->storeAsTheExecutorDoes($this->buildFindResponse('call_find_1'), 'call_find_1');

        $viewerSearch = $agentFileSearchResultsService->findFileSearchResultOfToolCall($this->buildConversation(), 'call_find_1');

        self::assertTrue($viewerSearch->hits->isEmpty());
        self::assertSame(2, $viewerSearch->hiddenHitCount);
    }

    public function testACallWithoutAStoredSearchIsNotFound(): void
    {
        $agentFileSearchResultsService = new StoredCallAgentFileSearchResultsService();
        $agentFileSearchResultsService->storedToolCallResultsByToolCallId['call_other'] = ComposedViewToolCallResult::fromStoredValues('call_other', 'COMPLETED', 'done', ['data' => ['lines' => []]]);

        $this->expectException(NotFoundException::class);
        $agentFileSearchResultsService->findFileSearchResultOfToolCall($this->buildConversation(), 'call_other');
    }

    public function testSearchAgainRunsTheStoredArgumentsFreshAndFiltersForTheViewer(): void
    {
        $agentFileSearchResultsService = new StoredCallAgentFileSearchResultsService();
        $agentFileSearchResultsService->storedToolCallResultsByToolCallId['call_find_1'] = $this->storeAsTheExecutorDoes($this->buildFindResponse('call_find_1'), 'call_find_1');
        $freshResponse = $this->buildFindResponse(null, ['drive/1', 'drive/2']);
        $freshToolResult = new ToolResult('fresh lines');
        $freshToolResult->bindableResult = ComposedViewBindableResultRecord::forResult($freshResponse->toObject(forPersistence: false), false, [])->toStoredArray();
        $agentFileSearchResultsService->toolResultOfSearchAgain = $freshToolResult;

        $freshSearch = $agentFileSearchResultsService->searchFilesAgain($this->buildConversation(), 'call_find_1');

        self::assertCount(1, $agentFileSearchResultsService->searchAgainArguments);
        $toolArguments = $agentFileSearchResultsService->searchAgainArguments[0]->toToolArguments();
        self::assertSame(['query' => 'plan', 'kinds' => ['PDF'], 'limit' => 20, 'readTop' => false], $toolArguments, 'no continuation, no first page');
        self::assertSame(['drive/1', 'drive/2'], array_map(static fn (AgentDriveFile $agentDriveFile): string => $agentDriveFile->reference, $freshSearch->hits->getElements()));
        self::assertSame(0, $freshSearch->hiddenHitCount);
    }

    public function testAStoredSearchStaysWithinTheCallsBudget(): void
    {
        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        for ($hitIndex = 0; $hitIndex < 100; $hitIndex++) {
            $agentDriveFile = new AgentDriveFile();
            $agentDriveFile->storeName = InMemoryAgentDriveStore::STORE_NAME;
            $agentDriveFile->reference = 'drive/' . $hitIndex;
            $agentDriveFile->name = str_repeat('Long file name ', 6) . $hitIndex . '.pdf';
            $agentDriveFile->path = 'reports/' . $agentDriveFile->name;
            $agentDriveFile->matchedPassage = str_repeat('a passage of the file ', 40);
            $agentDriveFindAnswer->hits->add($agentDriveFile);
        }
        $agentDriveFindAnswer->hitCount = 100;

        $agentFileSearchResult = AgentFileSearchResult::fromFindAnswer($agentDriveFindAnswer, new AgentFileSearchArguments());

        self::assertLessThanOrEqual(AgentFileSearchResult::MAX_STORED_BYTES, strlen((string)json_encode($agentFileSearchResult->toObject())));
        self::assertGreaterThan(0, $agentFileSearchResult->hitsOmittedForSize);
        self::assertSame(100, $agentFileSearchResult->hits->count() + $agentFileSearchResult->hitsOmittedForSize);
        self::assertLessThanOrEqual(AgentFileSearchResult::MAX_STORED_PASSAGE_CHARACTERS, mb_strlen((string)$agentFileSearchResult->hits->first()->matchedPassage));
    }

    /**
     * The `findFiles` answer of a search for "plan": hits drive/1 (stored under an older name, marked, on page 4) and
     * drive/9, one place searched, a place not mounted here and a refused connection.
     *
     * @param string[] $references
     */
    protected function buildFindResponse(?string $toolCallId, array $references = ['drive/1', 'drive/9'], bool $blockRenders = true): AgentDriveFindMcpResponseDto
    {
        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        foreach ($references as $reference) {
            $agentDriveFile = new AgentDriveFile();
            $agentDriveFile->storeName = InMemoryAgentDriveStore::STORE_NAME;
            $agentDriveFile->reference = $reference;
            $agentDriveFile->name = $reference === 'drive/1' ? 'Old plan.md' : 'Other.pdf';
            $agentDriveFile->path = 'reports/' . $agentDriveFile->name;
            $agentDriveFile->rankClass = AgentDriveFile::RANK_CLASS_PHRASE;
            $agentDriveFile->matchedPassage = 'the plan for spring';
            $agentDriveFile->matchedPage = 4;
            $agentDriveFile->nameHighlights = AgentDriveTextRanges::fromRanges([['start' => 4, 'length' => 4]]);
            $agentDriveFindAnswer->hits->add($agentDriveFile);
        }
        $agentDriveFindAnswer->hitCount = count($references);
        $agentDriveFindAnswer->belowCutCount = 3;
        $agentDriveFindAnswer->durationMilliseconds = 37;
        $agentDriveFindAnswer->searchedAt = DateTime::fromTimestamp(1765600000);
        $agentDriveSearchedPlace = AgentDriveSearchedPlace::of('own drive', 'drivespaces/own', InMemoryAgentDriveStore::STORE_NAME);
        $agentDriveSearchedPlace->hitCount = count($references);
        $agentDriveFindAnswer->searchedPlaces->add($agentDriveSearchedPlace);

        $agentFileSearchArguments = new AgentFileSearchArguments();
        $agentFileSearchArguments->query = 'plan';
        $agentFileSearchArguments->kinds = ['PDF'];
        $agentFileSearchArguments->limit = 20;
        $agentFileSearchResult = AgentFileSearchResult::fromFindAnswer($agentDriveFindAnswer, $agentFileSearchArguments);
        $agentFileSearchResult->addSkippedPlacesOfNotes(['Not mounted here: drivespaces/private (only for the owner).'], $this->buildRefusedConnection());

        $agentDriveFindMcpResponseDto = new AgentDriveFindMcpResponseDto();
        $agentDriveFindMcpResponseDto->lines = ['## own drive', '- reports/Old plan.md'];
        $agentDriveFindMcpResponseDto->setFileSearch($agentFileSearchResult, $toolCallId, $blockRenders);
        return $agentDriveFindMcpResponseDto;
    }

    protected function buildRefusedConnection(): AgentDriveSkippedConnectionDrives
    {
        $agentDriveSkippedConnectionDrives = new AgentDriveSkippedConnectionDrives();
        $agentDriveSkippedConnectionDrive = new \DDD\Domain\AI\Entities\Drives\AgentDriveSkippedConnectionDrive();
        $agentDriveSkippedConnectionDrive->connectionLabel = 'Team drive';
        $agentDriveSkippedConnectionDrive->reason = 'The connection is paused.';
        $agentDriveSkippedConnectionDrives->add($agentDriveSkippedConnectionDrive);
        return $agentDriveSkippedConnectionDrives;
    }

    /** The stored result of a call as the executor keeps it: the structured shape of the answer, read back from JSON */
    protected function storeAsTheExecutorDoes(AgentDriveFindMcpResponseDto $agentDriveFindMcpResponseDto, string $toolCallId): ComposedViewToolCallResult
    {
        $storedRecord = json_decode((string)json_encode(
            ComposedViewBindableResultRecord::forResult($agentDriveFindMcpResponseDto->toObject(forPersistence: false), false, [])->toStoredArray()
        ), true);
        return ComposedViewToolCallResult::fromStoredValues($toolCallId, 'COMPLETED', $agentDriveFindMcpResponseDto->toLlmMarkdown(), $storedRecord);
    }

    protected function buildConversation(): AIConversation
    {
        $aIConversation = new AIConversation();
        $aIConversation->id = 41;
        $aIConversation->agentSpaceId = null;
        return $aIConversation;
    }
}
