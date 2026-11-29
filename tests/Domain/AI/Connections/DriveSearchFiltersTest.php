<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\SmallChunkGoogleDriveWorkspaceClient;
use DDD\Tests\Agents\Support\UnitTestCase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;

/** The one filter set of drive searches: Google `q` operators, the FAKE drive, refusals */
class DriveSearchFiltersTest extends UnitTestCase
{
    protected const string FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

    /** @var array<int, array{method: string, url: string, options: array<string, mixed>}> */
    protected array $sentRequests = [];

    /** @var Response[] */
    protected array $queuedResponses = [];

    public function testDatesAndTypesBecomeGoogleQueryOperatorsWithTheLastDayIncluded(): void
    {
        $searchFilters = new AgentConnectionDriveSearchFilters(modifiedFrom: '2026-11-01', modifiedTo: '2026-11-30', createdTo: '2026-12-31', types: ['PDF', 'IMAGE']);
        self::assertSame([
            "modifiedTime >= '2026-11-01T00:00:00'",
            "modifiedTime < '2026-12-01T00:00:00'",
            "createdTime < '2027-01-01T00:00:00'",
            "(mimeType = 'application/pdf' or mimeType contains 'image/')",
        ], $searchFilters->toGoogleQueryClauses());
        self::assertSame(['modifiedFrom', 'modifiedTo', 'createdTo', 'types'], $searchFilters->getGivenFilterNames());
    }

    public function testAWrongDayAnUnknownTypeANegativeSizeAndAnUnsupportedFilterAreRefused(): void
    {
        foreach ([
            static fn() => new AgentConnectionDriveSearchFilters(modifiedFrom: '29.11.2026'),
            static fn() => new AgentConnectionDriveSearchFilters(types: ['VIDEO']),
            static fn() => new AgentConnectionDriveSearchFilters(minSizeBytes: -1),
            static fn() => (new AgentConnectionDriveSearchFilters(minSizeBytes: 10))->requireSupported(AgentConnectionDriveSearchFilters::FOLDER_SEARCH_FILTERS),
        ] as $refusedCall) {
            try {
                $refusedCall();
                self::fail('refused expected');
            } catch (AgentConnectionRefusedException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testSizeAndTypeAreMatchedOnTheAnswerAndANativeDocumentFailsASizeRange(): void
    {
        $searchFilters = new AgentConnectionDriveSearchFilters(types: ['SPREADSHEET'], minSizeBytes: 100, maxSizeBytes: 1000);
        self::assertTrue($searchFilters->matchesType('text/csv', false));
        self::assertFalse($searchFilters->matchesType('application/pdf', false));
        self::assertFalse($searchFilters->matchesType('application/vnd.google-apps.folder', true), 'a shared drive only for SHARED_DRIVE');
        self::assertTrue($searchFilters->matchesSize(500));
        self::assertFalse($searchFilters->matchesSize(null));
        self::assertTrue(AgentConnectionDriveSearchFilters::matchesDayRange('2026-11-29T23:30:00Z', '2026-11-29', '2026-11-29'));
        self::assertFalse(AgentConnectionDriveSearchFilters::matchesDayRange(null, '2026-11-29', null));
    }

    public function testTheGoogleFolderSearchBelowAFolderAsksTheTreeAndLeavesSharedDrivesOut(): void
    {
        $driveClient = $this->buildClient(
            static::jsonResponse(['files' => [['id' => 'sub-1'], ['id' => 'sub-2']]]),
            static::jsonResponse(['files' => []]),
            static::jsonResponse(['files' => [['id' => 'sub-2', 'name' => 'Offers', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['sub-1']]]]),
        );
        $searchFilters = new AgentConnectionDriveSearchFilters(modifiedFrom: '2026-11-01', inFolderId: 'top');
        $driveItems = $driveClient->searchDriveFoldersWithFilters('Off', null, 25, $searchFilters);
        self::assertSame(['sub-2'], self::itemIdsOf($driveItems));
        self::assertCount(3, $this->sentRequests, 'no drives.list: dates and a folder leave shared drives out');
        self::assertSame("mimeType = 'application/vnd.google-apps.folder' and trashed = false and ('top' in parents)", $this->sentRequests[0]['options']['query']['q']);
        self::assertSame(
            "mimeType = 'application/vnd.google-apps.folder' and trashed = false and name contains 'Off' and modifiedTime >= '2026-11-01T00:00:00' and ('top' in parents or 'sub-1' in parents or 'sub-2' in parents)",
            $this->sentRequests[2]['options']['query']['q']
        );
        self::assertArrayNotHasKey('orderBy', $this->sentRequests[2]['options']['query']);
    }

    public function testTheFakeFolderSearchAppliesTheSameFilters(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'top', 'name' => 'Offers top', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'modifiedTime' => '2026-10-01T10:00:00Z'],
            ['id' => 'sub-1', 'name' => 'Offers 2026', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['top'], 'modifiedTime' => '2026-11-10T10:00:00Z'],
            ['id' => 'sub-2', 'name' => 'Offers old', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['sub-1'], 'modifiedTime' => '2026-09-10T10:00:00Z'],
            ['id' => 'elsewhere', 'name' => 'Offers elsewhere', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'modifiedTime' => '2026-11-10T10:00:00Z'],
            ['id' => 'drive-1', 'name' => 'Offers drive', 'mimeType' => self::FOLDER_MIME_TYPE, 'driveId' => 'drive-1'],
        ]]]);
        $fakeAdapter = new FakeAgentConnectionAdapter();
        self::assertSame(['drive-1', 'top', 'sub-1', 'sub-2', 'elsewhere'], self::itemIdsOf($fakeAdapter->searchDriveFoldersWithFilters('offers', null, 50, new AgentConnectionDriveSearchFilters())));
        self::assertSame(['sub-1'], self::itemIdsOf($fakeAdapter->searchDriveFoldersWithFilters('offers', null, 50, new AgentConnectionDriveSearchFilters(modifiedFrom: '2026-11-01', inFolderId: 'top'))));
        self::assertSame(['drive-1'], self::itemIdsOf($fakeAdapter->searchDriveFoldersWithFilters('offers', null, 50, new AgentConnectionDriveSearchFilters(types: ['SHARED_DRIVE']))));
    }

    public function testTheItemSearchFiltersByWordsTypeDateSizeAndFolderAndGoogleSortsNeverWithFullText(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'top', 'name' => 'Kunden', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive']],
            ['id' => 'offer-pdf', 'name' => 'Angebot.pdf', 'mimeType' => 'application/pdf', 'parents' => ['top'], 'size' => '5000', 'modifiedTime' => '2026-11-20T08:00:00Z'],
            ['id' => 'offer-doc', 'name' => 'Angebot', 'mimeType' => 'application/vnd.google-apps.document', 'parents' => ['top'], 'modifiedTime' => '2026-11-21T08:00:00Z'],
            ['id' => 'old-pdf', 'name' => 'Angebot alt.pdf', 'mimeType' => 'application/pdf', 'parents' => ['top'], 'size' => '5000', 'modifiedTime' => '2025-01-01T08:00:00Z'],
            ['id' => 'other-pdf', 'name' => 'Angebot fremd.pdf', 'mimeType' => 'application/pdf', 'parents' => ['my-drive'], 'size' => '5000', 'modifiedTime' => '2026-11-20T08:00:00Z'],
        ]]]);
        $fakeAdapter = new FakeAgentConnectionAdapter();
        $searchFilters = new AgentConnectionDriveSearchFilters(modifiedFrom: '2026-11-01', types: ['PDF', 'GOOGLE_DOC'], inFolderId: 'top');
        self::assertSame(['offer-pdf', 'offer-doc'], self::itemIdsOf($fakeAdapter->searchDriveItemsWithFilters('angebot', null, 50, $searchFilters)));
        self::assertSame(['offer-pdf'], self::itemIdsOf($fakeAdapter->searchDriveItemsWithFilters('', null, 50, new AgentConnectionDriveSearchFilters(minSizeBytes: 1000, inFolderId: 'top', modifiedFrom: '2026-01-01'))), 'no words, a native document has no size');

        $driveClient = $this->buildClient(
            static::jsonResponse(['files' => [
                ['id' => 'big', 'name' => 'Angebot.pdf', 'mimeType' => 'application/pdf', 'size' => '9000'],
                ['id' => 'small', 'name' => 'Angebot klein.pdf', 'mimeType' => 'application/pdf', 'size' => '10'],
            ], 'nextPageToken' => 'p2']),
        );
        $hits = $driveClient->searchDriveItemsWithFilters('Angebot', null, 100, new AgentConnectionDriveSearchFilters(types: ['PDF'], minSizeBytes: 1000));
        self::assertSame(['big'], self::itemIdsOf($hits));
        self::assertSame('p2', $hits->nextPageToken, 'the provider page goes on behind the size filter');
        self::assertSame("trashed = false and (name contains 'Angebot' or fullText contains 'Angebot') and (mimeType = 'application/pdf')", $this->sentRequests[0]['options']['query']['q']);
        self::assertArrayNotHasKey('orderBy', $this->sentRequests[0]['options']['query']);
    }

    /** @return string[] */
    protected static function itemIdsOf(AgentConnectionDriveItems $driveItems): array
    {
        return array_map(static fn(AgentConnectionDriveItem $driveItem): string => $driveItem->itemId, array_values($driveItems->getElements()));
    }

    protected function buildClient(Response ...$responses): SmallChunkGoogleDriveWorkspaceClient
    {
        $this->sentRequests = [];
        $this->queuedResponses = $responses;
        $httpClient = $this->createMock(ClientInterface::class);
        $httpClient->method('request')->willReturnCallback(function (string $method, $url, array $options = []): Response {
            $this->sentRequests[] = ['method' => $method, 'url' => (string)$url, 'options' => $options];
            $response = array_shift($this->queuedResponses);
            self::assertNotNull($response, 'a request more than the test expects: ' . $method . ' ' . $url);
            return $response;
        });
        return new SmallChunkGoogleDriveWorkspaceClient($httpClient);
    }

    /** @param array<string, mixed> $payload */
    protected static function jsonResponse(array $payload): Response
    {
        return new Response(200, ['Content-Type' => 'application/json; charset=UTF-8'], (string)json_encode($payload));
    }
}
