<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\Connections\PagedSearchFakeAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\SlowPagedSearchFakeAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Drives\ConnectionRootsGroupedFileFinder;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The folder roots of ONE Google connection searched with one query over the connection (Google cannot search a
 * folder tree in one query): each hit assigned to its root by its ancestry (the mirror's known folders first, the
 * rest read at the provider), a hit under no root dropped before it is counted, a small root whose hits come on a
 * later page paged until they come (never "nothing found" for an unread page) or named as not searched completely at
 * the deadline, and each root paging on alone with its own continuation.
 */
class DriveRootsOfOneConnectionSearchTest extends UnitTestCase
{
    protected const string FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        FakeAgentConnectionAdapter::reset();
        parent::tearDown();
    }

    public function testOneQueryOverTheConnectionAssignsEachHitToItsRootAndDropsTheRest(): void
    {
        $this->seedDrive(['root-a' => 3, 'root-b' => 2], outsideHitCount: 4, sparseRootHitCount: 0);
        $driveAdapter = new PagedSearchFakeAgentConnectionAdapter();

        $rootSearches = (new AgentConnectionDriveScopeService())->searchInsideRootsOfConnection($driveAdapter, $this->buildConnection(), AgentConnectionAccess::asOwner(), 'Offer', 10, ['root-a', 'root-b'], ['root-b' => ['root-b-sub']]);

        self::assertSame([null], $driveAdapter->searchPageTokens, 'ONE provider search for both roots');
        self::assertSame(['Offer root-a 1', 'Offer root-a 2', 'Offer root-a 3'], $this->namesOf($rootSearches->findByRootItemId('root-a')->driveItems));
        self::assertSame(['Offer root-b 1', 'Offer root-b 2'], $this->namesOf($rootSearches->findByRootItemId('root-b')->driveItems));
        self::assertNull($rootSearches->findByRootItemId('root-a')->driveItems->nextPageToken, 'the provider is exhausted: no more');
        self::assertNotContains('root-b-sub', $driveAdapter->readItemIds, 'a folder the mirror knows inside a root is not read at the provider');
        foreach ($rootSearches->getElements() as $rootSearch) {
            foreach ($rootSearch->driveItems->getElements() as $driveItem) {
                self::assertStringNotContainsString('outside', $driveItem->name, 'a hit under no root is dropped');
            }
        }
    }

    public function testASmallRootWhoseHitsComeOnPageThreeIsPagedUntilTheyCome(): void
    {
        $this->seedDrive(['root-a' => 2], outsideHitCount: 230, sparseRootHitCount: 2);
        $driveAdapter = new PagedSearchFakeAgentConnectionAdapter();

        $rootSearches = (new AgentConnectionDriveScopeService())->searchInsideRootsOfConnection($driveAdapter, $this->buildConnection(), AgentConnectionAccess::asOwner(), 'Offer', 2, ['root-a', 'root-sparse']);

        self::assertSame([null, '100', '200'], $driveAdapter->searchPageTokens, 'paged on until the small root had its hits');
        self::assertSame(['Offer root-sparse 1', 'Offer root-sparse 2'], $this->namesOf($rootSearches->findByRootItemId('root-sparse')->driveItems), 'never "nothing found" for a page not read');
        self::assertCount(2, $rootSearches->findByRootItemId('root-a')->driveItems);
    }

    public function testASmallRootNotReachedByTheDeadlineIsNamedAsNotSearchedCompletelyAndPagesOnAlone(): void
    {
        $this->seedDrive(['root-a' => 2], outsideHitCount: 230, sparseRootHitCount: 2);
        $slowAdapter = new SlowPagedSearchFakeAgentConnectionAdapter();
        $slowAdapter->roundTripMicroseconds = 100_000;
        $agentConnectionDriveScopeService = new AgentConnectionDriveScopeService();
        $agentConnection = $this->buildConnection();

        $agentConnectionDriveScopeService->setSearchDeadlineHr(hrtime(true) + 250_000_000);
        $rootSearches = $agentConnectionDriveScopeService->searchInsideRootsOfConnection($slowAdapter, $agentConnection, AgentConnectionAccess::asOwner(), 'Offer', 2, ['root-a', 'root-sparse']);
        $agentConnectionDriveScopeService->setSearchDeadlineHr(null);

        $sparseItems = $rootSearches->findByRootItemId('root-sparse')->driveItems;
        self::assertSame(0, $sparseItems->count());
        self::assertTrue($sparseItems->isCutByDeadline, 'not searched completely, never "nothing found"');
        self::assertNotNull($sparseItems->nextPageToken, 'with its "more"');
        self::assertFalse($rootSearches->findByRootItemId('root-a')->driveItems->isCutByDeadline, 'a root whose page was full stands');

        $pagedOn = $agentConnectionDriveScopeService->searchInsideRoots(new PagedSearchFakeAgentConnectionAdapter(), $agentConnection, AgentConnectionAccess::asOwner(), 'Offer', 2, $sparseItems->nextPageToken, 'root-sparse');
        self::assertSame(['Offer root-sparse 1', 'Offer root-sparse 2'], $this->namesOf($pagedOn), 'the root goes on alone with its own continuation');
    }

    public function testThreeRootsOfOneConnectionAreThreeSetsOfOneProviderSearch(): void
    {
        $this->seedDrive(['root-a' => 3, 'root-b' => 2, 'root-c' => 1], outsideHitCount: 5, sparseRootHitCount: 0);
        $driveAdapter = new PagedSearchFakeAgentConnectionAdapter();
        $groupedFileFinder = new ConnectionRootsGroupedFileFinder(new AgentConnectionDriveScopeService(), $driveAdapter, $this->buildConnection());
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([$groupedFileFinder]);
        $agentDriveMounts = new AgentDriveMounts();
        foreach (['root-a', 'root-b', 'root-c'] as $rootId) {
            $agentDriveMount = new AgentDriveMount();
            $agentDriveMount->storeName = 'connected';
            $agentDriveMount->mountName = 'google-' . $rootId;
            $agentDriveMount->spaceKey = $rootId;
            $agentDriveMount->title = 'Google Drive ' . $rootId;
            $agentDriveMount->isConnectedDrive = true;
            $agentDriveMounts->add($agentDriveMount);
        }
        $agentDriveFindRequest = new AgentDriveFindRequest();
        $agentDriveFindRequest->query = 'Offer';
        $agentDriveFindRequest->limit = 2;

        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $agentDriveMounts, $agentDriveFindRequest, null);

        self::assertSame(1, $groupedFileFinder->groupedSearchCount, 'the roots of one connection: one grouped search');
        self::assertSame([null], $driveAdapter->searchPageTokens, 'one provider request');
        self::assertSame(3, $agentDriveFindAnswer->resultSets->count(), 'one set per root');
        self::assertSame(2, $agentDriveFindAnswer->resultSets->findByPlaceKey('drivespaces/google-root-a')->hitCount);
        self::assertTrue($agentDriveFindAnswer->resultSets->findByPlaceKey('drivespaces/google-root-a')->hasMore);
        self::assertSame(1, $agentDriveFindAnswer->resultSets->findByPlaceKey('drivespaces/google-root-c')->hitCount);
        self::assertFalse($agentDriveFindAnswer->resultSets->findByPlaceKey('drivespaces/google-root-c')->hasMore);
        self::assertSame(5, $agentDriveFindAnswer->hitCount, 'the hits outside the roots are not counted');
    }

    /**
     * The fake drive: the roots (folders in My Drive), `root-b-sub` inside root-b, per root its hits, then
     * `$outsideHitCount` hits in a folder outside every root, then `$sparseRootHitCount` hits of `root-sparse` (a
     * search page holds 100 items)
     *
     * @param array<string, int> $hitCountsByRoot
     */
    protected function seedDrive(array $hitCountsByRoot, int $outsideHitCount, int $sparseRootHitCount): void
    {
        $items = [
            ['id' => 'outside', 'name' => 'Private', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'root-sparse', 'name' => 'Small root', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'],
        ];
        foreach (array_keys($hitCountsByRoot) as $rootId) {
            $items[] = ['id' => $rootId, 'name' => 'Team ' . $rootId, 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'];
        }
        $items[] = ['id' => 'root-b-sub', 'name' => 'Sub', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['root-b'], 'version' => '1'];
        foreach ($hitCountsByRoot as $rootId => $hitCount) {
            for ($hitNumber = 1; $hitNumber <= $hitCount; $hitNumber++) {
                $parentId = $rootId === 'root-b' && $hitNumber === 2 ? 'root-b-sub' : $rootId;
                $items[] = ['id' => $rootId . '-hit-' . $hitNumber, 'name' => 'Offer ' . $rootId . ' ' . $hitNumber, 'mimeType' => 'text/plain', 'parents' => [$parentId], 'headRevisionId' => '1'];
            }
        }
        for ($hitNumber = 1; $hitNumber <= $outsideHitCount; $hitNumber++) {
            $items[] = ['id' => 'outside-hit-' . $hitNumber, 'name' => 'Offer outside ' . $hitNumber, 'mimeType' => 'text/plain', 'parents' => ['outside'], 'headRevisionId' => '1'];
        }
        for ($hitNumber = 1; $hitNumber <= $sparseRootHitCount; $hitNumber++) {
            $items[] = ['id' => 'sparse-hit-' . $hitNumber, 'name' => 'Offer root-sparse ' . $hitNumber, 'mimeType' => 'text/plain', 'parents' => ['root-sparse'], 'headRevisionId' => '1'];
        }
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => $items]]);
    }

    protected function buildConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 61;
        $agentConnection->displayName = 'Team drive';
        $agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(
            AgentConnectionScopeBoundary::of('FOLDER', 'root-a'),
            AgentConnectionScopeBoundary::of('FOLDER', 'root-b'),
            AgentConnectionScopeBoundary::of('FOLDER', 'root-c'),
            AgentConnectionScopeBoundary::of('FOLDER', 'root-sparse')
        );
        return $agentConnection;
    }

    /** @return string[] */
    protected function namesOf(AgentConnectionDriveItems $driveItems): array
    {
        return array_values(array_map(static fn ($driveItem): string => $driveItem->name, $driveItems->getElements()));
    }
}
