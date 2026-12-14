<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use DDD\Domain\AI\Services\Drives\AgentDriveFileFinder;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveParallelSearchesService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Domain\AI\Services\Drives\AgentDriveFindSideBySideTest;
use DDD\Tests\Agents\Support\Connections\SlowPagedSearchFakeAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Utils as GuzzleUtils;

/**
 * One `findFiles` over three roots of a connected drive whose provider answers every request after 0.1 s (a test
 * server): each root needs many requests (the refused folder listing, the search page, a walk up the parents per hit).
 * The roots run side by side — every request of a root goes out in one Argus round with the requests of the other
 * roots (lock-step) — and the deadline bounds the whole call.
 */
class DriveSearchDeadlineTest extends UnitTestCase
{
    protected const string FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

    public const int ROUND_TRIP_MICROSECONDS = 100_000;

    /** @var array<string, float[]> Per root: the seconds its search started and ended (from the run's start) */
    protected array $searchTimesByRoot = [];

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        AgentDriveFindSideBySideTest::stopTestServer();
        parent::tearDownAfterClass();
    }

    public function testTheRootsRunSideBySideAndOverlap(): void
    {
        $parallelSeconds = $this->runSearchOverThreeRoots(true, 10.0, $parallelAnswer);
        $parallelTimes = $this->searchTimesByRoot;
        $sequentialSeconds = $this->runSearchOverThreeRoots(false, 10.0, $sequentialAnswer);
        fwrite(STDERR, sprintf("\n[findFiles connected roots] 3 roots, 0.1 s per provider call: side by side %.2f s, one after another %.2f s\n", $parallelSeconds, $sequentialSeconds));

        self::assertSame($sequentialAnswer->hitCount, $parallelAnswer->hitCount, 'the same hits either way');
        self::assertLessThan($sequentialSeconds * 0.6, $parallelSeconds, 'side by side, not root after root');
        [$firstStart, $firstEnd] = $parallelTimes['root-a'];
        foreach (['root-b', 'root-c'] as $otherRoot) {
            [$otherStart, $otherEnd] = $parallelTimes[$otherRoot];
            self::assertTrue($otherStart < $firstEnd && $firstStart < $otherEnd, 'root-a and ' . $otherRoot . ' overlap in time');
        }
    }

    public function testTheDeadlineBoundsTheWholeCall(): void
    {
        $deadlineSeconds = 1.0;
        $elapsedSeconds = $this->runSearchOverThreeRoots(true, $deadlineSeconds, $agentDriveFindAnswer);
        fwrite(STDERR, sprintf("\n[findFiles connected roots] deadline %.1f s: %.2f s\n", $deadlineSeconds, $elapsedSeconds));

        self::assertLessThan($deadlineSeconds + 0.5, $elapsedSeconds, 'the deadline plus one round and the merge');
        self::assertSame(3, $agentDriveFindAnswer->searchedPlaces->count() + $agentDriveFindAnswer->skippedPlaces->count(), 'every root is named');
        self::assertNotEmpty(array_filter($agentDriveFindAnswer->notes, static fn (string $note): bool => str_contains($note, 'not searched')), 'a root cut by the deadline is named as partial');
        self::assertNull($agentDriveFindAnswer->continuation, 'no combined continuation over the roots');
        foreach ($agentDriveFindAnswer->resultSets->getElements() as $agentDriveFindResultSet) {
            if ($agentDriveFindResultSet->isCutByDeadline || $agentDriveFindResultSet->isTimedOut()) {
                self::assertNotNull($agentDriveFindResultSet->continuation, 'a root cut by the deadline goes on with its own continuation');
            }
        }
    }

    /** One findFiles over the three roots; the seconds it took */
    protected function runSearchOverThreeRoots(bool $throughParallelTransport, float $deadlineSeconds, ?AgentDriveFindAnswer &$agentDriveFindAnswer): float
    {
        $port = AgentDriveFindSideBySideTest::startTestServer();
        $items = [];
        foreach (['root-a', 'root-b', 'root-c'] as $rootId) {
            $items[] = ['id' => $rootId, 'name' => 'Team ' . $rootId, 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'];
        }
        for ($hitNumber = 1; $hitNumber <= 12; $hitNumber++) {
            $parentId = match ($hitNumber % 4) { 0 => 'root-a', 1 => 'root-b', 2 => 'root-c', default => 'outside-' . $hitNumber };
            $items[] = ['id' => sprintf('hit-%02d', $hitNumber), 'name' => 'Offer ' . $hitNumber, 'mimeType' => 'text/plain', 'parents' => [$parentId], 'headRevisionId' => '1'];
            if (str_starts_with($parentId, 'outside-')) {
                $items[] = ['id' => $parentId, 'name' => 'Private ' . $hitNumber, 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'];
            }
        }
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => $items]]);
        /** @var AgentDriveParallelSearchesService $agentDriveParallelSearchesService */
        $agentDriveParallelSearchesService = DDDService::instance()->getService(AgentDriveParallelSearchesService::class);
        $roundTripHttpClient = new GuzzleClient(['handler' => HandlerStack::create($throughParallelTransport ? $agentDriveParallelSearchesService->buildFiberAwareHandler(GuzzleUtils::chooseHandler()) : GuzzleUtils::chooseHandler())]);
        $adaptersByRoot = [];
        foreach (['root-a', 'root-b', 'root-c'] as $rootId) {
            $slowAdapter = new SlowPagedSearchFakeAgentConnectionAdapter();
            $slowAdapter->refusesFolderListings = true;
            $slowAdapter->roundTripMicroseconds = static::ROUND_TRIP_MICROSECONDS;
            $slowAdapter->roundTripHttpClient = $roundTripHttpClient;
            $slowAdapter->roundTripUrl = 'http://127.0.0.1:' . $port . '/';
            $slowAdapter->servedRootId = $rootId;
            $adaptersByRoot[$rootId] = $slowAdapter;
        }
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 51;
        $agentConnection->displayName = 'Team drive';
        $agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(
            AgentConnectionScopeBoundary::of('FOLDER', 'root-a'),
            AgentConnectionScopeBoundary::of('FOLDER', 'root-b'),
            AgentConnectionScopeBoundary::of('FOLDER', 'root-c')
        );
        $this->searchTimesByRoot = [];
        $runStartedAt = hrtime(true);
        $searchTimesByRoot = &$this->searchTimesByRoot;
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new class (new AgentConnectionDriveScopeService(), $adaptersByRoot, $agentConnection, $runStartedAt, $searchTimesByRoot) implements AgentDriveFileFinder {
            /** @param array<string, SlowPagedSearchFakeAgentConnectionAdapter> $adaptersByRoot */
            public function __construct(
                protected AgentConnectionDriveScopeService $scopeService,
                protected array $adaptersByRoot,
                protected AgentConnection $agentConnection,
                protected int $runStartedAt,
                protected array &$searchTimesByRoot
            ) {
            }

            public function getStoreName(): string
            {
                return 'connected';
            }

            public function searchesMount(AgentDriveMount $agentDriveMount): bool
            {
                return true;
            }

            public function findFiles(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): AgentDriveFindResult
            {
                $startedSeconds = (hrtime(true) - $this->runStartedAt) / 1e9;
                $deadlineBefore = $this->scopeService->setSearchDeadlineHr($agentDriveFindRequest->searchDeadlineHr);
                try {
                    $foundItems = $this->scopeService->searchInsideRoots($this->adaptersByRoot[$agentDriveMount->spaceKey], $this->agentConnection, AgentConnectionAccess::asOwner(), 'Offer', $agentDriveFindRequest->limit, $agentDriveFindRequest->continuation, $agentDriveMount->spaceKey);
                } finally {
                    $this->scopeService->setSearchDeadlineHr($deadlineBefore);
                }
                $this->searchTimesByRoot[$agentDriveMount->spaceKey] = [$startedSeconds, (hrtime(true) - $this->runStartedAt) / 1e9];
                $agentDriveFindResult = new AgentDriveFindResult();
                $agentDriveFindResult->placeLine = 'place ' . $agentDriveMount->mountName;
                foreach ($foundItems->getElements() as $foundItem) {
                    $agentDriveFile = new AgentDriveFile();
                    $agentDriveFile->path = 'drivespaces/' . $agentDriveMount->mountName . '/' . $foundItem->name;
                    $agentDriveFile->reference = 'external/' . $foundItem->itemId;
                    $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
                }
                $agentDriveFindResult->isCutByDeadline = $foundItems->isCutByDeadline;
                $agentDriveFindResult->continuation = $foundItems->nextPageToken;
                return $agentDriveFindResult;
            }
        }]);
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
        Config::overrideSettingForTest(AgentDriveFindService::SETTING_MOUNT_DEADLINE_SECONDS, $deadlineSeconds);
        $agentDriveFindRequest = new AgentDriveFindRequest();
        $agentDriveFindRequest->query = 'Offer';
        $agentDriveFindRequest->limit = 100;

        $startedAt = hrtime(true);
        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $agentDriveMounts, $agentDriveFindRequest, null);
        return (hrtime(true) - $startedAt) / 1e9;
    }
}
