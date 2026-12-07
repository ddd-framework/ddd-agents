<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootRulesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use DDD\Tests\Agents\Support\Connections\MyDriveSearchRecordingFakeAgentConnectionAdapter;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The whole My Drive as one root (rule MY_DRIVE): listed and searched like a folder root, the search over the account's
 * own drive only (no shared drive, nothing merely shared with the account), new folders in it reached without a new
 * root.
 */
class DriveMyDriveRootSearchTest extends IntegrationTestCase
{
    protected const string FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

    protected MyDriveSearchRecordingFakeAgentConnectionAdapter $driveAdapter;

    protected AgentConnection $agentConnection;

    protected AgentConnectionDriveScopeService $scopeService;

    /** @var array<int, array<string, mixed>> the fake drive's items */
    protected array $driveItemsJson = [];

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        $this->driveItemsJson = [
            ['id' => 'my-drive-id', 'name' => 'My Drive', 'mimeType' => self::FOLDER_MIME_TYPE, 'ownedByMe' => true, 'version' => '1'],
            ['id' => 'clients', 'name' => 'Clients', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive-id'], 'ownedByMe' => true, 'version' => '1'],
            ['id' => 'offer-top', 'name' => 'Offer top', 'mimeType' => 'text/plain', 'parents' => ['my-drive-id'], 'ownedByMe' => true, 'headRevisionId' => '1'],
            ['id' => 'offer-clients', 'name' => 'Offer clients', 'mimeType' => 'text/plain', 'parents' => ['clients'], 'ownedByMe' => true, 'headRevisionId' => '1'],
            ['id' => 'team-drive', 'name' => 'Team', 'mimeType' => self::FOLDER_MIME_TYPE, 'driveId' => 'team-drive', 'version' => '1'],
            ['id' => 'offer-team', 'name' => 'Offer team', 'mimeType' => 'text/plain', 'parents' => ['team-drive'], 'driveId' => 'team-drive', 'headRevisionId' => '1'],
            ['id' => 'offer-shared', 'name' => 'Offer shared', 'mimeType' => 'text/plain', 'parents' => ['someone-elses-folder'], 'ownedByMe' => false, 'sharedWithMe' => true, 'headRevisionId' => '1'],
        ];
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => $this->driveItemsJson]]);
        $this->driveAdapter = new MyDriveSearchRecordingFakeAgentConnectionAdapter();
        $driveAdapter = $this->driveAdapter;
        $this->replaceService(AgentConnectionDriveRootRulesService::class, new class ($driveAdapter) extends AgentConnectionDriveRootRulesService {
            public function __construct(protected DriveAgentConnectionAdapter $testDriveAdapter)
            {
            }

            protected function findDriveAdapter(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
            {
                return $this->testDriveAdapter;
            }

            protected function findMyDriveItem(DriveAgentConnectionAdapter $driveAdapter): \DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem
            {
                // Google answers `files.get('root')` with the top folder's own id
                return $driveAdapter->getDriveItem('my-drive-id');
            }
        });
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 51;
        $this->agentConnection->displayName = 'Own drive';
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, AgentConnectionScopeBoundary::FOLDER_RULE_MY_DRIVE)
        );
        $this->scopeService = new AgentConnectionDriveScopeService();
    }

    public function testTheRootIsMyDriveAndItIsListedLikeAFolder(): void
    {
        self::assertSame(['my-drive-id'], $this->scopeService->findRootIds($this->agentConnection, AgentConnectionAccess::asOwner()));
        $children = $this->scopeService->listFolderInsideRoots($this->driveAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'my-drive-id', null, 50);
        self::assertSame(['clients', 'offer-top'], $this->itemIdsOf($children));
        self::assertSame('offer-clients', $this->scopeService->requireItemInsideRoots($this->driveAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer-clients')->itemId);
        foreach (['offer-team', 'offer-shared'] as $outsideItemId) {
            try {
                $this->scopeService->requireItemInsideRoots($this->driveAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), $outsideItemId);
                self::fail($outsideItemId . ' lies outside My Drive');
            } catch (AgentConnectionRefusedException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheSearchRunsOverTheOwnDriveOnlyAndKeepsOnlyItsItems(): void
    {
        $hits = $this->scopeService->searchInsideRoots($this->driveAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 20);
        self::assertSame(['offer-top', 'offer-clients'], $this->itemIdsOf($hits), 'no shared drive, nothing merely shared with the account');
        self::assertSame(['offer'], $this->driveAdapter->myDriveSearchQueries, 'the own drive\'s corpus');
        self::assertSame([], $this->driveAdapter->corpusSearchQueries, 'never the whole corpus');

        $filteredHits = $this->scopeService->searchInsideRoots($this->driveAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 20, null, 'my-drive-id', [], new AgentConnectionDriveSearchFilters(inFolderId: 'clients'));
        self::assertSame(['offer-clients'], $this->itemIdsOf($filteredHits), 'with filters, the root named');
        self::assertSame([], $this->driveAdapter->corpusSearchQueries);
    }

    public function testANewFolderInMyDriveIsReachedWithoutANewRoot(): void
    {
        $this->scopeService->searchInsideRoots($this->driveAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 20);
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ...$this->driveItemsJson,
            ['id' => 'projects', 'name' => 'Projects', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['my-drive-id'], 'ownedByMe' => true, 'version' => '1'],
            ['id' => 'offer-projects', 'name' => 'Offer projects', 'mimeType' => 'text/plain', 'parents' => ['projects'], 'ownedByMe' => true, 'headRevisionId' => '1'],
        ]]]);
        $this->scopeService->forgetWalks();
        self::assertSame(['my-drive-id'], $this->scopeService->findRootIds($this->agentConnection, AgentConnectionAccess::asOwner()), 'the roots did not change');
        $hits = $this->scopeService->searchInsideRoots($this->driveAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 20);
        self::assertContains('offer-projects', $this->itemIdsOf($hits));
        self::assertSame(['offer-projects'], $this->itemIdsOf($this->scopeService->listFolderInsideRoots($this->driveAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'projects', null, 50)));
    }

    public function testWithMoreRootsTheSearchRunsOverTheWholeCorpusAsBefore(): void
    {
        $this->agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, AgentConnectionScopeBoundary::FOLDER_RULE_MY_DRIVE),
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER, 'team-drive')
        );
        $hits = $this->scopeService->searchInsideRoots($this->driveAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), 'offer', 20);
        self::assertSame(['offer-top', 'offer-clients', 'offer-team'], $this->itemIdsOf($hits));
        self::assertSame([], $this->driveAdapter->myDriveSearchQueries);
        self::assertSame(['offer'], $this->driveAdapter->corpusSearchQueries);
    }

    /** @return string[] */
    protected function itemIdsOf(\DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems $driveItems): array
    {
        return array_map(static fn($driveItem): string => $driveItem->itemId, array_values($driveItems->getElements()));
    }
}
