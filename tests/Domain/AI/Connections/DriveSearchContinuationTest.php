<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchContinuation;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use DDD\Tests\Agents\Support\Connections\PagedSearchFakeAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\SmallPageAgentConnectionDriveScopeService;
use DDD\Tests\Agents\Support\Connections\WalkOnlyAgentConnectionDriveScopeService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Search inside the roots, continued: the continuation pages over the FILTERED hits without a gap or a repeat (also
 * when the page limit of one call ends it), is bound to its search, and with one root named only that root's hits
 * come back (own walk memory, known folders end a walk, a shared drive is searched alone).
 */
class DriveSearchContinuationTest extends UnitTestCase
{
    protected const string FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

    protected PagedSearchFakeAgentConnectionAdapter $pagedAdapter;

    protected AgentConnection $agentConnection;

    /** @var string[] the hits below root-a, in the order the provider answers them */
    protected array $hitIdsBelowRootA = [];

    /** @var string[] the hits below root-b, in the order the provider answers them */
    protected array $hitIdsBelowRootB = [];

    protected function setUp(): void
    {
        $items = [
            ['id' => 'root-a', 'name' => 'Team A', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'sub-a', 'name' => 'Sub', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['root-a'], 'version' => '1'],
            ['id' => 'deep-a', 'name' => 'Deep', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['sub-a'], 'version' => '1'],
            ['id' => 'root-b', 'name' => 'Team B', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'outside', 'name' => 'Private', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'drive-x', 'name' => 'Shared drive X', 'mimeType' => self::FOLDER_MIME_TYPE, 'driveId' => 'drive-x', 'version' => '1'],
            ['id' => 'folder-x', 'name' => 'In the drive', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['drive-x'], 'driveId' => 'drive-x', 'version' => '1'],
        ];
        // 30 hits in the provider's order: two of three lie outside the roots, the others below root-a at changing
        // depths, so a page of hits never ends where a provider page ends
        $parentsOfInsideHits = ['root-a', 'sub-a', 'deep-a'];
        for ($hitNumber = 1; $hitNumber <= 30; $hitNumber++) {
            $hitId = sprintf('hit-%02d', $hitNumber);
            $isInside = $hitNumber % 3 === 0;
            $items[] = ['id' => $hitId, 'name' => 'Offer ' . $hitNumber, 'mimeType' => 'text/plain', 'parents' => [$isInside ? $parentsOfInsideHits[($hitNumber / 3) % 3] : 'outside'], 'headRevisionId' => '1'];
            if ($isInside) {
                $this->hitIdsBelowRootA[] = $hitId;
            }
        }
        foreach (['b-1', 'b-2', 'b-3'] as $hitId) {
            $items[] = ['id' => $hitId, 'name' => 'Offer ' . $hitId, 'mimeType' => 'text/plain', 'parents' => ['root-b'], 'headRevisionId' => '1'];
            $this->hitIdsBelowRootB[] = $hitId;
        }
        foreach (['x-1', 'x-2', 'x-3', 'x-4', 'x-5'] as $hitId) {
            $items[] = ['id' => $hitId, 'name' => 'Offer ' . $hitId, 'mimeType' => 'text/plain', 'parents' => ['folder-x'], 'driveId' => 'drive-x', 'headRevisionId' => '1'];
        }
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => $items]]);
        $this->pagedAdapter = new PagedSearchFakeAgentConnectionAdapter();
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 41;
        $this->agentConnection->displayName = 'Team drive';
        $this->agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(
            AgentConnectionScopeBoundary::of('FOLDER', 'root-a'),
            AgentConnectionScopeBoundary::of('FOLDER', 'root-b'),
            AgentConnectionScopeBoundary::of('FOLDER', 'drive-x')
        );
    }

    public function testTheContinuationPagesOverFilteredHitsWithoutGapOrRepeat(): void
    {
        $scopeService = new SmallPageAgentConnectionDriveScopeService();
        $collectedHitIds = [];
        $continuation = null;
        $pagesOfHits = 0;
        do {
            $pageOfHits = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 3, $continuation);
            self::assertLessThanOrEqual(3, $pageOfHits->count());
            foreach ($pageOfHits->getElements() as $driveItem) {
                $collectedHitIds[] = $driveItem->itemId;
            }
            $continuation = $pageOfHits->nextPageToken;
            $pagesOfHits++;
            self::assertLessThan(40, $pagesOfHits, 'the search ends');
        } while ($continuation !== null);

        $expectedHitIds = [...$this->hitIdsBelowRootA, ...$this->hitIdsBelowRootB, 'x-1', 'x-2', 'x-3', 'x-4', 'x-5'];
        self::assertSame($expectedHitIds, $collectedHitIds, 'every hit inside the roots once, in the provider\'s order');
        self::assertGreaterThan(5, $pagesOfHits, 'the hits came in several pages');
    }

    public function testThePageLimitOfOneCallEndsItWithAContinuation(): void
    {
        $scopeService = new SmallPageAgentConnectionDriveScopeService();
        // two provider pages of four items per call: at most eight items are looked at, far fewer than twenty hits
        $firstCall = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 20);
        self::assertSame(['hit-03', 'hit-06'], array_map([self::class, 'itemIdOf'], $firstCall->getElements()));
        self::assertNotNull($firstCall->nextPageToken, 'the caller goes on where the page limit stopped');
        self::assertSame([null, '4'], $this->pagedAdapter->searchPageTokens);

        $secondCall = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 20, $firstCall->nextPageToken);
        self::assertSame(['hit-09', 'hit-12', 'hit-15'], array_map([self::class, 'itemIdOf'], $secondCall->getElements()));
        self::assertSame([null, '4', '8', '12'], $this->pagedAdapter->searchPageTokens, 'the second call starts at the next provider page');
    }

    public function testAContinuationInsideAProviderPageReadsThatPageAgainFromItsPosition(): void
    {
        $scopeService = new SmallPageAgentConnectionDriveScopeService();
        // hit-03 is the third item of the first provider page: the first page of hits ends inside that page
        $firstHit = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 1);
        self::assertSame(['hit-03'], array_map([self::class, 'itemIdOf'], $firstHit->getElements()));
        $continuation = AgentConnectionDriveSearchContinuation::fromToken($firstHit->nextPageToken, AgentConnectionDriveSearchContinuation::keyOfSearch(41, 'offer', null));
        self::assertNull($continuation->pageToken, 'still the first provider page');
        self::assertSame(3, $continuation->positionInPage, 'behind the hit');

        $secondHit = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 1, $firstHit->nextPageToken);
        self::assertSame(['hit-06'], array_map([self::class, 'itemIdOf'], $secondHit->getElements()));
        self::assertSame([null, null, '4'], $this->pagedAdapter->searchPageTokens);
    }

    public function testTheLastHitOfTheLastPageEndsTheSearch(): void
    {
        $scopeService = new AgentConnectionDriveScopeService();
        $allHits = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 50);
        self::assertSame(18, $allHits->count());
        self::assertNull($allHits->nextPageToken, 'fewer hits than asked: the end');
        $exactlyAll = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 18);
        self::assertSame(18, $exactlyAll->count());
        self::assertNull($exactlyAll->nextPageToken, 'the last hit was the last item of the last page');
        self::assertSame(0, $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'nothing matches this', 5)->count());
    }

    public function testACallerWithoutContinuationGetsTheSameHitsAsBefore(): void
    {
        $scopeService = new AgentConnectionDriveScopeService();
        $firstHits = $scopeService->searchInsideRoots(new FakeAgentConnectionAdapter(), $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 4);
        self::assertSame(array_slice($this->hitIdsBelowRootA, 0, 4), array_map([self::class, 'itemIdOf'], $firstHits->getElements()));
    }

    public function testAContinuationIsBoundToItsSearch(): void
    {
        $scopeService = new SmallPageAgentConnectionDriveScopeService();
        $firstPage = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 2);
        foreach ([
            'another query' => ['offer 2', null, $firstPage->nextPageToken],
            'another root' => ['offer', 'root-b', $firstPage->nextPageToken],
            'no token of ours' => ['offer', null, 'not-a-continuation'],
            'a provider token passed as it is' => ['offer', null, '4'],
        ] as $case => [$query, $onlyRootItemId, $continuation]) {
            try {
                $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), $query, 2, $continuation, $onlyRootItemId);
                self::fail($case . ' must be refused');
            } catch (AgentConnectionRefusedException $refused) {
                self::assertStringContainsString('does not belong to this search', $refused->getMessage(), $case);
            }
        }
        $otherConnection = clone $this->agentConnection;
        $otherConnection->id = 42;
        $this->expectException(AgentConnectionRefusedException::class);
        $scopeService->searchInsideRoots($this->pagedAdapter, $otherConnection, AgentConnectionAccess::asOwner(), 'offer', 2, $firstPage->nextPageToken);
    }

    public function testOnlyTheHitsBelowTheNamedRootComeBack(): void
    {
        $scopeService = new AgentConnectionDriveScopeService();
        $hitsBelowRootB = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 50, null, 'root-b');
        self::assertSame($this->hitIdsBelowRootB, array_map([self::class, 'itemIdOf'], $hitsBelowRootB->getElements()));
        self::assertNull($hitsBelowRootB->nextPageToken);

        // the walks to root-b alone are remembered apart: a hit below root-a is still inside the roots of the reach
        $allHits = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 50);
        self::assertSame(18, $allHits->count());
        self::assertTrue($scopeService->isInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), $this->pagedAdapter->getDriveItem('hit-03')));
        // and the other way round: what is inside some root is not inside root-b
        $hitsBelowRootBAgain = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 50, null, 'root-b');
        self::assertSame($this->hitIdsBelowRootB, array_map([self::class, 'itemIdOf'], $hitsBelowRootBAgain->getElements()));
    }

    public function testARootThatIsNoneOfTheReachIsRefused(): void
    {
        $scopeService = new AgentConnectionDriveScopeService();
        foreach (['outside', 'sub-a', 'unknown'] as $noRootItemId) {
            try {
                $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 5, null, $noRootItemId);
                self::fail($noRootItemId . ' is no root of the reach');
            } catch (AgentConnectionRefusedException $refused) {
                self::assertStringContainsString('is no released root', $refused->getMessage());
            }
        }
        self::assertSame([], $this->pagedAdapter->searchPageTokens, 'nothing was searched');
    }

    public function testASmallTreeBelowTheRootDecidesEveryHitWithoutAWalk(): void
    {
        $scopeService = new AgentConnectionDriveScopeService();
        $hits = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'Offer 6', 5, null, 'root-a');
        self::assertSame(['hit-06'], array_map([self::class, 'itemIdOf'], $hits->getElements()));
        self::assertSame(['root-a'], $this->pagedAdapter->readItemIds, 'the tree was listed: no ancestor of a hit was read');
        $withoutOutside = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'Offer 1', 50, null, 'root-a');
        self::assertNotContains('hit-01', array_map([self::class, 'itemIdOf'], $withoutOutside->getElements()));
    }

    public function testKnownFoldersEndAWalkAtOnceAndAreNeverRemembered(): void
    {
        $scopeService = new WalkOnlyAgentConnectionDriveScopeService();
        // hit-06 lies in deep-a (below sub-a below root-a): the walk reads deep-a and sub-a
        $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'Offer 6', 5, null, 'root-a');
        self::assertSame(['root-a', 'deep-a', 'sub-a'], $this->pagedAdapter->readItemIds);

        $scopeService->forgetWalks();
        $this->pagedAdapter->readItemIds = [];
        $withKnownFolders = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'Offer 6', 5, null, 'root-a', ['deep-a', 'sub-a']);
        self::assertSame(['hit-06'], array_map([self::class, 'itemIdOf'], $withKnownFolders->getElements()));
        self::assertSame(['root-a'], $this->pagedAdapter->readItemIds, 'only the root itself was read (is it a shared drive): no ancestor of the hit');

        // a caller's stale knowledge keeps a hit in its own search, but answers no later check
        $scopeService->forgetWalks();
        $staleKnowledge = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'Offer 1', 50, null, 'root-a', ['outside']);
        self::assertContains('hit-01', array_map([self::class, 'itemIdOf'], $staleKnowledge->getElements()));
        self::assertFalse($scopeService->isInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), $this->pagedAdapter->getDriveItem('hit-01')));
        $withoutKnowledge = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'Offer 1', 50, null, 'root-a');
        self::assertNotContains('hit-01', array_map([self::class, 'itemIdOf'], $withoutKnowledge->getElements()));
    }

    public function testASharedDriveAsTheRootIsSearchedAlone(): void
    {
        $scopeService = new SmallPageAgentConnectionDriveScopeService();
        $firstPage = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 3, null, 'drive-x');
        self::assertSame(['x-1', 'x-2', 'x-3'], array_map([self::class, 'itemIdOf'], $firstPage->getElements()));
        self::assertSame(['drive-x'], $this->pagedAdapter->searchedSharedDriveIds, 'the provider searched only that drive');
        self::assertSame([], $this->pagedAdapter->searchPageTokens, 'the whole corpus was not searched');
        self::assertSame(['drive-x'], $this->pagedAdapter->readItemIds, 'no walk: every item of the drive lies below its root');

        $secondPage = $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 3, $firstPage->nextPageToken, 'drive-x');
        self::assertSame(['x-4', 'x-5'], array_map([self::class, 'itemIdOf'], $secondPage->getElements()));
        self::assertNull($secondPage->nextPageToken);
        self::assertSame(['drive-x'], $this->pagedAdapter->readItemIds, 'the root is asked once per reach');

        // a folder as the root keeps the corpus search and the walk
        $scopeService->searchInsideRoots($this->pagedAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 3, null, 'root-b');
        self::assertNotSame([], $this->pagedAdapter->searchPageTokens);
        self::assertSame(['drive-x'], array_values(array_unique($this->pagedAdapter->searchedSharedDriveIds)), 'no other drive was searched alone');
    }

    public function testTheContinuationTokenIsOpaqueAndRoundTrips(): void
    {
        $searchKey = AgentConnectionDriveSearchContinuation::keyOfSearch(41, 'offer', 'root-a');
        $token = (new AgentConnectionDriveSearchContinuation('provider/token+with=signs', 7, $searchKey))->toToken();
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $token, 'safe in a URL');
        $continuation = AgentConnectionDriveSearchContinuation::fromToken($token, $searchKey);
        self::assertSame('provider/token+with=signs', $continuation->pageToken);
        self::assertSame(7, $continuation->positionInPage);
        foreach ([null, ''] as $startToken) {
            $start = AgentConnectionDriveSearchContinuation::fromToken($startToken, $searchKey);
            self::assertNull($start->pageToken);
            self::assertSame(0, $start->positionInPage);
        }
        self::assertNotSame($searchKey, AgentConnectionDriveSearchContinuation::keyOfSearch(41, 'offer', null));
    }

    public static function itemIdOf(AgentConnectionDriveItem $driveItem): string
    {
        return $driveItem->itemId;
    }
}
