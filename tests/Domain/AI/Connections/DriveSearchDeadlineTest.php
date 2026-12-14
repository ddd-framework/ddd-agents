<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use DDD\Domain\AI\Services\Drives\AgentDriveFileFinder;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\Connections\SlowPagedSearchFakeAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * One `findFiles` over three roots of one connected drive with a slow provider (every round trip 0.3 s; unbounded,
 * a walk up a deep folder chain takes seconds) ends within the mount deadline plus the merge: the walk checks the
 * budget before every provider round trip, and the roots share one budget instead of taking it each.
 */
class DriveSearchDeadlineTest extends UnitTestCase
{
    protected const string FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

    public const float MOUNT_DEADLINE_SECONDS = 1.5;

    /** @var float Seconds past the deadline the call may take: one round trip in flight and the merge */
    public const float MARGIN_SECONDS = 0.6;

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testThreeSlowRootsEndWithinTheDeadline(): void
    {
        $items = [];
        foreach (['root-a', 'root-b', 'root-c'] as $rootId) {
            $items[] = ['id' => $rootId, 'name' => 'Team ' . $rootId, 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive'], 'version' => '1'];
        }
        // the folders cannot be listed (the search walks up the parents of every hit); 60 hits, a quarter of them
        // outside below deep folder chains
        for ($folderNumber = 1; $folderNumber <= 45; $folderNumber++) {
            $items[] = ['id' => 'folder-' . $folderNumber, 'name' => 'Folder ' . $folderNumber, 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['root-a'], 'version' => '1'];
        }
        for ($hitNumber = 1; $hitNumber <= 60; $hitNumber++) {
            $parentId = match ($hitNumber % 4) { 0 => 'root-a', 1 => 'root-b', 2 => 'root-c', default => 'outside-' . $hitNumber };
            $items[] = ['id' => sprintf('hit-%02d', $hitNumber), 'name' => 'Offer ' . $hitNumber, 'mimeType' => 'text/plain', 'parents' => [$parentId], 'headRevisionId' => '1'];
            if (str_starts_with($parentId, 'outside-')) {
                // a deep chain of folders outside the roots: the walk of one such hit costs 8 provider reads
                for ($depth = 0; $depth < 8; $depth++) {
                    $folderId = $depth === 0 ? $parentId : $parentId . '-up-' . $depth;
                    $items[] = ['id' => $folderId, 'name' => 'Private ' . $hitNumber . '.' . $depth, 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => [$depth === 7 ? 'my-drive' : $parentId . '-up-' . ($depth + 1)], 'version' => '1'];
                }
            }
        }
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => $items]]);
        $slowAdapter = new SlowPagedSearchFakeAgentConnectionAdapter();
        $slowAdapter->refusesFolderListings = true;
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 51;
        $agentConnection->displayName = 'Team drive';
        $agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(
            AgentConnectionScopeBoundary::of('FOLDER', 'root-a'),
            AgentConnectionScopeBoundary::of('FOLDER', 'root-b'),
            AgentConnectionScopeBoundary::of('FOLDER', 'root-c')
        );
        $scopeService = new AgentConnectionDriveScopeService();
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new class ($scopeService, $slowAdapter, $agentConnection) implements AgentDriveFileFinder {
            public function __construct(
                protected AgentConnectionDriveScopeService $scopeService,
                protected SlowPagedSearchFakeAgentConnectionAdapter $slowAdapter,
                protected AgentConnection $agentConnection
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
                $deadlineBefore = $this->scopeService->setSearchDeadlineHr($agentDriveFindRequest->searchDeadlineHr);
                try {
                    $foundItems = $this->scopeService->searchInsideRoots($this->slowAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'Offer', $agentDriveFindRequest->limit, $agentDriveFindRequest->continuation, $agentDriveMount->spaceKey);
                } finally {
                    $this->scopeService->setSearchDeadlineHr($deadlineBefore);
                }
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
            $agentDriveMount->mountName = 'google-drive-' . $rootId;
            $agentDriveMount->spaceKey = $rootId;
            $agentDriveMount->title = 'Google Drive ' . $rootId;
            $agentDriveMount->isConnectedDrive = true;
            $agentDriveMounts->add($agentDriveMount);
        }
        Config::overrideSettingForTest(AgentDriveFindService::SETTING_MOUNT_DEADLINE_SECONDS, static::MOUNT_DEADLINE_SECONDS);
        $agentDriveFindRequest = new AgentDriveFindRequest();
        $agentDriveFindRequest->query = 'Offer';
        $agentDriveFindRequest->limit = 100;

        $startedAt = hrtime(true);
        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $agentDriveMounts, $agentDriveFindRequest, null);
        $elapsedSeconds = (hrtime(true) - $startedAt) / 1e9;
        fwrite(STDERR, sprintf("\n[findFiles deadline] 3 slow roots: %.2f s (deadline %.1f s, %d provider round trips)\n", $elapsedSeconds, static::MOUNT_DEADLINE_SECONDS, $slowAdapter->roundTripCount));

        self::assertLessThan(static::MOUNT_DEADLINE_SECONDS + static::MARGIN_SECONDS, $elapsedSeconds, 'one call ends at the deadline plus the merge, never N × deadline');
        self::assertSame(3, $agentDriveFindAnswer->searchedPlaces->count() + $agentDriveFindAnswer->skippedPlaces->count(), 'every root is named: searched (maybe partly) or not searched in time');
        self::assertNotNull($agentDriveFindAnswer->continuation, 'what the deadline cut goes on with the continuation');
        $cutNotes = array_filter($agentDriveFindAnswer->notes, static fn (string $note): bool => str_contains($note, 'not searched'));
        self::assertNotEmpty($cutNotes, 'a place cut by the deadline is named as partial');
    }
}
