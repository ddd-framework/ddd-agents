<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionReleases;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveReleasesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootPathsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootReleasesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootRulesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDrivePlaceLevelsService;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootFilesLevelPostRequestDto;
use DDD\Tests\Agents\Support\Connections\FixtureDriveRootSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveItemsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveItemsSearchGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootItemPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootReleasePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootReleaseRevokePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootReleasesGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootRevokePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootsGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionMainPostRequestDto;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsOverviewMCPPackage;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionReleasePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionSettingsPostRequestDto;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDriveReleasesService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDriveRootReleasesService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDriveRootsService;
use DDD\Tests\Agents\Support\Connections\InMemoryPermissionsAgentConnectionConnectsService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\InMemoryCacheGroupDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use DDD\Infrastructure\Cache\Cache;
use Throwable;

/**
 * The drive routes of a connection, each with who may: reading needs a readable connection, attaching, removing,
 * checking, searching, releasing to a space, restricting and following the connection need a manageable one,
 * assigning and discovering the system right; a release of a root is taken back by the person who made it or the
 * system right. And what the answers carry: the ended roots, the releases of the roots, the spaces and the labels.
 */
class AdminAgentConnectionDrivesTraitTest extends IntegrationTestCase
{
    protected const int CONNECTION_ID = 41;
    protected const int OWNER_ACCOUNT_ID = 4;
    protected const int MEMBER_ACCOUNT_ID = 5;
    protected const int STRANGER_ACCOUNT_ID = 6;
    protected const int SPACE_A = 13;
    protected const int SPACE_B = 14;

    protected InMemoryAgentConnectionDriveReleasesService $driveReleasesService;

    protected AdminAgentConnectionDrivesFixtureController $controller;

    protected AgentConnectionDriveRootPathsService $driveRootPathsService;

    protected AgentConnection $agentConnection;

    protected InMemoryCacheGroupDouble $placesCache;

    protected FixtureDriveRootSchemaService $driveRootSchemaService;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'drive-2', 'name' => 'Sales drive', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => 'drive-2', 'version' => '1'],
            ['id' => 'drive-1', 'name' => 'Marketing drive', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => 'drive-1', 'version' => '1'],
            ['id' => 'drive-1-folder', 'name' => 'Campaigns', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['drive-1'], 'driveId' => 'drive-1', 'version' => '1'],
            ['id' => 'root-a', 'name' => 'Marketing plans', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root'], 'version' => '1'],
            ['id' => 'root-b', 'name' => 'Reports', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root'], 'version' => '1'],
            ['id' => 'loose-file', 'name' => 'current.csv', 'mimeType' => 'text/csv', 'parents' => ['root'], 'headRevisionId' => '1'],
            ['id' => 'shared-1', 'name' => 'Shared in', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['elsewhere'], 'version' => '1', 'sharedWithMe' => true],
            ['id' => 'shared-top', 'name' => 'Partner plans', 'mimeType' => 'application/vnd.google-apps.folder', 'version' => '1', 'ownedByMe' => false],
            ['id' => 'shared-file', 'name' => 'Shared sheet', 'mimeType' => 'application/vnd.google-apps.spreadsheet', 'parents' => ['elsewhere'], 'version' => '1', 'sharedWithMe' => true],
            ['id' => 'root', 'name' => 'My Drive', 'mimeType' => 'application/vnd.google-apps.folder', 'version' => '1'],
        ]]]);
        $this->driveReleasesService = new InMemoryAgentConnectionDriveReleasesService();
        $agentConnectionsService = $this->driveReleasesService->inMemoryConnectionsService;
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = self::CONNECTION_ID;
        $this->agentConnection->displayName = 'Team drive';
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $this->agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $agentConnectionsService->connectionsById[self::CONNECTION_ID] = $this->agentConnection;
        $agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_A, self::SPACE_B];
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::SPACE_A];
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->id = 130;
        $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_AGENT_SPACE;
        $agentConnectionRelease->agentSpaceId = self::SPACE_A;
        $agentConnectionRelease->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $agentConnectionsService->releases->add($agentConnectionRelease);

        $this->replaceService(AgentConnectionsService::class, $agentConnectionsService);
        $this->replaceService(AgentConnectionDriveReleasesService::class, $this->driveReleasesService);
        // the column of the place levels exists (no database is asked)
        $this->driveRootSchemaService = new FixtureDriveRootSchemaService();
        $this->replaceService(AgentConnectionDriveRootSchemaService::class, $this->driveRootSchemaService);
        // a place's level stays on the in-memory row
        $this->replaceService(AgentConnectionDrivePlaceLevelsService::class, new class extends AgentConnectionDrivePlaceLevelsService {
            protected function storeFilesLevelOfPlace(AgentConnectionDriveRoot $agentConnectionDriveRoot): void
            {
            }
        });
        $this->replaceService(AgentConnectionDriveRootsService::class, new InMemoryAgentConnectionDriveRootsService($this->driveReleasesService));
        $this->replaceService(AgentConnectionDriveRootReleasesService::class, new InMemoryAgentConnectionDriveRootReleasesService($this->driveReleasesService));
        // the rules read the fake drive (the provider of the test connection has no configured adapter)
        $this->replaceService(AgentConnectionDriveRootRulesService::class, new class extends AgentConnectionDriveRootRulesService {
            protected function findDriveAdapter(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
            {
                return new FakeAgentConnectionAdapter();
            }
        });
        // the paths read the fake drive too, and keep places and last checks in a cache of the test
        $this->placesCache = new InMemoryCacheGroupDouble();
        $this->driveRootPathsService = new class ($this->placesCache) extends AgentConnectionDriveRootPathsService {
            public function __construct(public Cache $placesCacheOfTest)
            {
            }

            protected function findDriveAdapter(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
            {
                return new FakeAgentConnectionAdapter();
            }

            protected function getPlacesCache(): Cache
            {
                return $this->placesCacheOfTest;
            }
        };
        $this->replaceService(AgentConnectionDriveRootPathsService::class, $this->driveRootPathsService);
        $this->controller = new AdminAgentConnectionDrivesFixtureController();
        $this->signInAs(self::OWNER_ACCOUNT_ID);
    }

    public function testTheAnswerNamesWhereEachRootLiesAndWhenTheProviderConfirmedIt(): void
    {
        $this->addRoot('root-a');
        $this->addRoot('drive-1-folder');
        $this->addRoot('drive-1');
        $this->addRoot('shared-1');
        $this->addRoot('shared-top');
        $this->addRoot('root-b');
        $this->controller->removeAgentConnectionDriveRoot($this->rootItemRequest('root-b'));

        $rootsByItemId = $this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()));
        self::assertSame('My Drive › Marketing plans', $rootsByItemId['root-a']->path);
        self::assertSame(AgentConnectionDriveRoot::SECTION_MY_DRIVE, $rootsByItemId['root-a']->section);
        self::assertSame('Marketing drive › Campaigns', $rootsByItemId['drive-1-folder']->path);
        self::assertSame(AgentConnectionDriveRoot::SECTION_SHARED_DRIVE, $rootsByItemId['drive-1-folder']->section);
        self::assertSame('Marketing drive', $rootsByItemId['drive-1']->path);
        self::assertSame(AgentConnectionDriveRoot::SECTION_SHARED_DRIVE, $rootsByItemId['drive-1']->section);
        self::assertSame('Shared with me › Partner plans', $rootsByItemId['shared-top']->path, 'no parent listed and not the account\'s own');
        self::assertSame(AgentConnectionDriveRoot::SECTION_SHARED_WITH_ME, $rootsByItemId['shared-top']->section);
        self::assertNull($rootsByItemId['shared-1']->path, 'its parent could not be read: no answer, no guess');
        self::assertNull($rootsByItemId['shared-1']->section);
        self::assertNotNull($rootsByItemId['root-a']->lastCheckedAt, 'read at the provider: checked now');
        self::assertNull($rootsByItemId['root-b']->path, 'an ended root is not looked up');

        // the provider answers nothing: no path, no failure, the section by the stored kind
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => []]]);
        $this->driveRootPathsService->forgetPlaces($this->agentConnection);
        self::assertSame([], $this->placesCache->valuesByKey['agentConnectionDriveRootPlaces_' . self::CONNECTION_ID] ?? [], 'forgotten in the cache too');
        $rootsByItemId = $this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()));
        self::assertNull($rootsByItemId['root-a']->path);
        self::assertNull($rootsByItemId['root-a']->section);
        self::assertNull($rootsByItemId['drive-1']->path);
        self::assertSame(AgentConnectionDriveRoot::SECTION_SHARED_DRIVE, $rootsByItemId['drive-1']->section);
    }

    public function testAResolvedPlaceIsKeptInTheSharedCacheForTenMinutesWithItsLastCheck(): void
    {
        $this->addRoot('root-a');
        $this->addRoot('drive-1-folder');
        $this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()));
        $placesKey = 'agentConnectionDriveRootPlaces_' . self::CONNECTION_ID;
        self::assertSame(AgentConnectionDriveRootPathsService::PLACE_TTL_SECONDS, $this->placesCache->ttlSecondsByKey[$placesKey]);
        self::assertSame(600, AgentConnectionDriveRootPathsService::PLACE_TTL_SECONDS);
        self::assertSame('My Drive › Marketing plans', $this->placesCache->valuesByKey[$placesKey]['root-a']['path']);

        // another process (no memory of its own) and a provider that answers nothing: the places come from the cache
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => []]]);
        $this->driveRootPathsService->forgetPlaces();
        $rootsByItemId = $this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()));
        self::assertSame('My Drive › Marketing plans', $rootsByItemId['root-a']->path);
        self::assertSame(AgentConnectionDriveRoot::SECTION_MY_DRIVE, $rootsByItemId['root-a']->section);
        self::assertSame('Marketing drive › Campaigns', $rootsByItemId['drive-1-folder']->path);
        self::assertSame(AgentConnectionDriveRoot::SECTION_SHARED_DRIVE, $rootsByItemId['drive-1-folder']->section);
        self::assertNotNull($rootsByItemId['root-a']->lastCheckedAt, 'the last check of the read that resolved it, from the same cache');

        // older than ten minutes: asked again (and the provider answers nothing now)
        $this->placesCache->valuesByKey[$placesKey]['root-a']['resolvedAt'] = time() - AgentConnectionDriveRootPathsService::PLACE_TTL_SECONDS;
        $rootsByItemId = $this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()));
        self::assertNull($rootsByItemId['root-a']->path);
        self::assertSame('Marketing drive › Campaigns', $rootsByItemId['drive-1-folder']->path);
    }

    public function testAFailedParentReadLeavesThePlaceOpenAndIsNotKept(): void
    {
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'deep-folder', 'name' => 'Offers', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['parent-folder'], 'version' => '1'],
        ]]]);
        $this->addRoot('deep-folder');
        $rootsByItemId = $this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()));
        self::assertNull($rootsByItemId['deep-folder']->path, 'a failed read (also a transient one) is no answer');
        self::assertNull($rootsByItemId['deep-folder']->section, 'and never SHARED_WITH_ME');
        self::assertArrayNotHasKey('deep-folder', $this->placesCache->valuesByKey['agentConnectionDriveRootPlaces_' . self::CONNECTION_ID] ?? []);

        // the parent answers again: the next answer resolves it at once (nothing failed was kept)
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'deep-folder', 'name' => 'Offers', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['parent-folder'], 'version' => '1'],
            ['id' => 'parent-folder', 'name' => 'Sales', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root'], 'version' => '1'],
            ['id' => 'root', 'name' => 'My Drive', 'mimeType' => 'application/vnd.google-apps.folder', 'version' => '1'],
        ]]]);
        $rootsByItemId = $this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()));
        self::assertSame('My Drive › Sales › Offers', $rootsByItemId['deep-folder']->path);
        self::assertSame(AgentConnectionDriveRoot::SECTION_MY_DRIVE, $rootsByItemId['deep-folder']->section);
    }

    public function testACacheThatRefusesLeavesTheMemoryOfTheProcess(): void
    {
        $this->addRoot('root-a');
        $this->placesCache->failsEveryCall = true;
        $rootsByItemId = $this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()));
        self::assertSame('My Drive › Marketing plans', $rootsByItemId['root-a']->path, 'resolved at the provider, the answer does not fail');

        FakeAgentConnectionAdapter::seed(['drive' => ['items' => []]]);
        $rootsByItemId = $this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()));
        self::assertSame('My Drive › Marketing plans', $rootsByItemId['root-a']->path, 'the items read are still remembered in the process');
    }

    public function testTheMainRouteTakesTheRightsOfSharingAndTheAnswersNameTheMainConnection(): void
    {
        // the detail answer without the rows of the database (channels, audit): the summary is what this route changes
        $this->controller = new class extends AdminAgentConnectionDrivesFixtureController {
            protected function buildDetail(AgentConnection $agentConnection, Account $account): AdminAgentConnectionGetResponseDto
            {
                $responseDto = new AdminAgentConnectionGetResponseDto();
                $responseDto->connection = AgentConnectionsOverviewMCPPackage::summarize($agentConnection, $this->getAgentConnectionsServiceOfEndpoints(), (int)$account->id, AgentConnectionReach::acrossMemberSpaces());
                return $responseDto;
            }
        };
        $this->signInAs(self::OWNER_ACCOUNT_ID);
        $mainRequest = $this->mainRequest(self::SPACE_A, true);
        $this->signInAs(self::STRANGER_ACCOUNT_ID);
        $this->assertThrows(NotFoundException::class, fn() => $this->controller->setAgentConnectionMainInAgentSpace($mainRequest), 'a stranger does not learn that the connection exists');
        $this->signInAs(self::MEMBER_ACCOUNT_ID);
        $this->assertThrows(ForbiddenException::class, fn() => $this->controller->setAgentConnectionMainInAgentSpace($mainRequest), 'a member of the space reads but changes nothing');
        $this->signInAs(self::OWNER_ACCOUNT_ID);
        $this->controller->holdsOwnConnectionsRight = false;
        $this->assertThrows(ForbiddenException::class, fn() => $this->controller->setAgentConnectionMainInAgentSpace($mainRequest), 'the right to manage own connections is needed');
        $this->controller->holdsOwnConnectionsRight = true;
        $this->assertThrows(AgentConnectionRefusedException::class, fn() => $this->controller->setAgentConnectionMainInAgentSpace($this->mainRequest(self::SPACE_B, true)), 'not shared with that space');
        self::assertSame([], $this->controller->listAgentConnectionDriveRoots($this->rootsRequest())->mainFilesAgentSpaceIds);

        $detail = $this->controller->setAgentConnectionMainInAgentSpace($mainRequest);
        self::assertSame([self::SPACE_A], $detail->connection->mainInAgentSpaces->getAgentSpaceIdsOfCapability(AgentConnectionPermission::CAPABILITY_FILES));
        self::assertSame([self::SPACE_A], $this->controller->listAgentConnectionDriveRoots($this->rootsRequest())->mainFilesAgentSpaceIds);

        $this->controller->setAgentConnectionMainInAgentSpace($this->mainRequest(self::SPACE_A, false));
        self::assertSame([], $this->controller->listAgentConnectionDriveRoots($this->rootsRequest())->mainFilesAgentSpaceIds);
    }

    public function testByDefaultTheAccountsOfTheRootsAreLabelledFromTheConnectionsOwnIdentity(): void
    {
        $this->agentConnection->externalAddress = 'owner@example.com';
        $controller = new class extends AdminAgentConnectionDrivesFixtureController {
            public function buildLabelsForTest(AgentConnection $agentConnection, array $accountIds): array
            {
                $labels = [];
                foreach ($this->buildAccountLabelsFromConnectionIdentity($agentConnection, $accountIds)->getElements() as $agentInspectLabel) {
                    $labels[] = [$agentInspectLabel->id, $agentInspectLabel->label, $agentInspectLabel->description];
                }
                return $labels;
            }
        };
        self::assertSame([[self::OWNER_ACCOUNT_ID, 'owner@example.com', null]], $controller->buildLabelsForTest($this->agentConnection, [self::OWNER_ACCOUNT_ID, self::MEMBER_ACCOUNT_ID]), 'only the owner is known from the connection, never by the connection\'s own name');
        self::assertSame([], $controller->buildLabelsForTest($this->agentConnection, [self::MEMBER_ACCOUNT_ID]));
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        self::assertSame([], $controller->buildLabelsForTest($this->agentConnection, [self::OWNER_ACCOUNT_ID]), 'a system connection names no person');
    }

    public function testTheListCarriesKindsEndedRootsReleasesSpacesAndLabelsAndLeavesTheEndedOutOnRequest(): void
    {
        $sharedDriveRootId = $this->addRoot('drive-1');
        $this->addRoot('root-a');
        $this->addRoot('root-b');
        $this->controller->removeAgentConnectionDriveRoot($this->rootItemRequest('root-b'));
        $this->controller->releaseAgentConnectionDriveRootToAgentSpace($this->releaseRequest($sharedDriveRootId, self::SPACE_B));

        $responseDto = $this->controller->listAgentConnectionDriveRoots($this->rootsRequest());
        $rootsByItemId = $this->rootsByItemId($responseDto);
        self::assertSame(['drive-1', 'root-a', 'root-b'], array_keys($rootsByItemId), 'the revoked root is listed by default');
        self::assertSame(AgentConnectionDriveRoot::KIND_SHARED_DRIVE, $rootsByItemId['drive-1']->rootKind);
        self::assertSame(AgentConnectionDriveRoot::KIND_FOLDER, $rootsByItemId['root-a']->rootKind);
        self::assertTrue($rootsByItemId['drive-1']->restrictedToAgentSpaces);
        self::assertFalse($rootsByItemId['root-a']->restrictedToAgentSpaces);
        self::assertSame(AgentConnectionDriveRoot::STATUS_REVOKED, $rootsByItemId['root-b']->status);
        self::assertSame(self::OWNER_ACCOUNT_ID, $rootsByItemId['root-b']->revokedByAccountId);
        self::assertNotNull($rootsByItemId['root-b']->revokedAt);
        self::assertCount(1, $responseDto->driveRootReleases->getElements());
        self::assertSame(self::SPACE_B, $responseDto->driveRootReleases->first()->agentSpaceId);
        self::assertSame(self::OWNER_ACCOUNT_ID, $responseDto->driveRootReleases->first()->grantedByAccountId);
        self::assertSame([self::SPACE_A, self::SPACE_B], $responseDto->releasableAgentSpaceIds);
        self::assertSame([self::SPACE_A], $responseDto->connectionAgentSpaceIds, 'the space the connection itself is released to');
        self::assertSame(['Space 13', 'Space 14'], $this->labelsOf($responseDto->agentSpaceLabels->getElements()));
        self::assertSame(['Person 4'], $this->labelsOf($responseDto->accountLabels->getElements()));

        $withoutEnded = $this->rootsRequest();
        $withoutEnded->includeRevoked = false;
        self::assertSame(['drive-1', 'root-a'], array_keys($this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($withoutEnded))));
    }

    public function testARevokedRootIsAttachedAgainThroughTheAddRoute(): void
    {
        $rootId = $this->addRoot('root-a');
        $this->controller->removeAgentConnectionDriveRoot($this->rootItemRequest('root-a'));
        self::assertSame([], $this->agentConnection->getScopeBoundaryValues('FOLDER'));
        self::assertSame($rootId, $this->addRoot('root-a'));
        self::assertSame(['root-a'], $this->agentConnection->getScopeBoundaryValues('FOLDER'));
    }

    public function testTheCheckRouteMarksARootTheProviderLostAndTheAnswerKeepsIt(): void
    {
        $this->addRoot('root-a');
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'root-a', 'name' => 'Marketing plans', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root'], 'version' => '1', 'trashed' => true],
        ]]]);
        $responseDto = $this->controller->checkAgentConnectionDriveRoots($this->rootsRequest());
        self::assertSame('1 roots lost at the provider.', $responseDto->note);
        self::assertSame(AgentConnectionDriveRoot::STATUS_LOST, $this->rootsByItemId($responseDto)['root-a']->status);
        self::assertNull($this->rootsByItemId($responseDto)['root-a']->revokedByAccountId, 'nobody revoked it');
        self::assertSame(['Person 4'], $this->labelsOf($responseDto->accountLabels->getElements()), 'the person who attached it is still named');
    }

    public function testTheSearchRouteAnswersFoldersAndSharedDrivesByNameAndRefusesAShortQuery(): void
    {
        $requestDto = new AdminAgentConnectionDriveItemsSearchGetRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $requestDto->query = ' marketing ';
        $responseDto = $this->controller->searchAgentConnectionDriveItems($requestDto);
        $foundItemIds = [];
        foreach ($responseDto->driveItems->getElements() as $driveItem) {
            $foundItemIds[] = $driveItem->itemId;
        }
        self::assertSame(['drive-1', 'root-a'], $foundItemIds, 'the shared drive first');
        $requestDto->query = ' m ';
        $this->expectException(BadRequestException::class);
        $this->controller->searchAgentConnectionDriveItems($requestDto);
    }

    public function testEveryAnswerNamesTheSupportedRuleKindsOfADriveAndNoSearchFilterByDefault(): void
    {
        $responseDto = $this->controller->listAgentConnectionDriveRoots($this->rootsRequest());
        self::assertSame(AgentConnectionDriveRoot::RULE_KINDS, $responseDto->supportedRootKinds, 'a drive connection supports both rules');
        self::assertSame([], $responseDto->supportedSearchFilters);
        self::assertSame([], $responseDto->driveRootRuleResolutions->getElements());

        $this->controller->isDrive = false;
        $this->controller->supportedSearchFilters = [AdminAgentConnectionDriveItemsSearchGetRequestDto::FILTER_MODIFIED_FROM];
        $responseDto = $this->controller->listAgentConnectionDriveRoots($this->rootsRequest());
        self::assertSame([], $responseDto->supportedRootKinds, 'no rule without a drive adapter');
        self::assertSame(['modifiedFrom'], $responseDto->supportedSearchFilters);
    }

    public function testTheSearchRefusesAFilterItDoesNotApplyAndAnUnknownKind(): void
    {
        $requestDto = new AdminAgentConnectionDriveItemsSearchGetRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $requestDto->query = 'marketing';
        $requestDto->modifiedFrom = '2026-11-01';
        $requestDto->types = 'FOLDER';
        $requestDto->inFolderId = '';
        try {
            $this->controller->searchAgentConnectionDriveItems($requestDto);
            self::fail('a filter the search does not apply is refused');
        } catch (BadRequestException $exception) {
            self::assertSame('modifiedFrom, types: not supported by the search of this connection.', $exception->getMessage(), 'an empty filter is not named');
        }

        $this->controller->supportedSearchFilters = AdminAgentConnectionDriveItemsSearchGetRequestDto::FILTERS;
        self::assertNotNull($this->controller->searchAgentConnectionDriveItems($requestDto)->driveItems, 'supported filters pass');
        $requestDto->types = 'folder, PODCAST';
        $this->assertThrows(AgentConnectionRefusedException::class, fn() => $this->controller->searchAgentConnectionDriveItems($requestDto), 'a kind types does not know (400)');
    }

    public function testByDefaultTheSearchAppliesWhatTheDriveAdapterSupportsAndLeavesSharedDrivesOutBelowAFolder(): void
    {
        $this->controller->supportedSearchFilters = null;
        $requestDto = new AdminAgentConnectionDriveItemsSearchGetRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $requestDto->query = 'marketing';
        $responseDto = $this->controller->searchAgentConnectionDriveItems($requestDto);
        self::assertSame((new FakeAgentConnectionAdapter())->getSupportedDriveFolderSearchFilters(), $responseDto->supportedSearchFilters, 'the answer names what the adapter applies');
        self::assertNotContains(AdminAgentConnectionDriveItemsSearchGetRequestDto::FILTER_MIN_SIZE_BYTES, $responseDto->supportedSearchFilters, 'folders have no size');
        self::assertSame(['drive-1', 'root-a'], $this->itemIdsOf($responseDto->driveItems), 'without a filter the shared drive comes first');

        $requestDto->inFolderId = 'root';
        self::assertSame(['root-a'], $this->itemIdsOf($this->controller->searchAgentConnectionDriveItems($requestDto)->driveItems), 'below a folder: no shared drive');
        $requestDto->inFolderId = null;
        $requestDto->types = 'SHARED_DRIVE';
        self::assertSame(['drive-1'], $this->itemIdsOf($this->controller->searchAgentConnectionDriveItems($requestDto)->driveItems), 'only shared drives');
        $requestDto->types = null;
        $requestDto->minSizeBytes = 10;
        $this->assertThrows(AgentConnectionRefusedException::class, fn() => $this->controller->searchAgentConnectionDriveItems($requestDto), 'a size the folder search does not apply is refused (400)');
    }

    public function testARuleRootIsStoredWithoutAnItemAsARuleLineAndAnsweredWithWhatItCoversNow(): void
    {
        $responseDto = $this->controller->addAgentConnectionDriveRoot($this->ruleRootPostRequest(AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES));
        $ruleRoot = $this->driveReleasesService->findRuleRoot($this->agentConnection, AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES);
        self::assertNotNull($ruleRoot);
        self::assertNull($ruleRoot->itemId, 'a rule has no item');
        self::assertSame('All shared drives', $ruleRoot->itemName);
        self::assertSame(AgentConnectionDriveRoot::STATUS_ACTIVE, $ruleRoot->status);
        self::assertSame(self::OWNER_ACCOUNT_ID, $ruleRoot->grantedByAccountId);
        self::assertSame(['ALL_SHARED_DRIVES'], $this->agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE));
        self::assertSame([], $this->agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER), 'no item line');

        self::assertCount(1, $responseDto->driveRootRuleResolutions->getElements());
        $ruleResolution = $responseDto->driveRootRuleResolutions->getElements()[0];
        self::assertSame($ruleRoot->id, $ruleResolution->agentConnectionDriveRootId);
        self::assertSame(2, $ruleResolution->resolvedDriveCount, 'the two shared drives of the fake');
        self::assertSame(['drive-1', 'drive-2'], $this->itemIdsOf($ruleResolution->resolvedItems), 'by name');

        $this->assertThrows(ConflictException::class, fn() => $this->controller->addAgentConnectionDriveRoot($this->ruleRootPostRequest(AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES)), 'one active rule root per kind');
        $this->assertThrows(AgentConnectionRefusedException::class, fn() => $this->controller->releaseAgentConnectionDriveRootToAgentSpace($this->releaseRequest((int)$ruleRoot->id, self::SPACE_B)), 'a rule follows its connection');
        self::assertSame('0 roots lost at the provider.', $this->controller->checkAgentConnectionDriveRoots($this->rootsRequest())->note, 'a rule has no item to lose');
    }

    public function testARuleRootIsRemovedByItsKindAndAttachedAgainOnItsOwnRow(): void
    {
        $this->controller->addAgentConnectionDriveRoot($this->ruleRootPostRequest(AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES));
        $ruleRootId = $this->driveReleasesService->findRuleRoot($this->agentConnection, AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES)?->id;
        $this->assertThrows(BadRequestException::class, fn() => $this->controller->removeAgentConnectionDriveRoot($this->rootItemRequest('')), 'an empty item never names the rule');

        $removeRequest = $this->rootItemRequest('');
        $removeRequest->rootKind = AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES;
        $responseDto = $this->controller->removeAgentConnectionDriveRoot($removeRequest);
        self::assertSame(AgentConnectionDriveRoot::STATUS_REVOKED, $this->driveReleasesService->findRuleRoot($this->agentConnection, AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES)?->status);
        self::assertSame([], $this->agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE));
        self::assertSame([], $responseDto->driveRootRuleResolutions->getElements(), 'an ended rule stands for nothing');

        $this->controller->addAgentConnectionDriveRoot($this->ruleRootPostRequest(AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES));
        self::assertSame($ruleRootId, $this->driveReleasesService->findRuleRoot($this->agentConnection, AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES)?->id, 'the same row again');
        self::assertCount(1, $this->driveReleasesService->storedRoots);
    }

    public function testTheWholeAccountOnlyWhileTheConnectionIsTheOwnersAloneAndItKeepsItThere(): void
    {
        $wholeAccount = $this->ruleRootPostRequest(AgentConnectionDriveRoot::KIND_WHOLE_ACCOUNT);
        $this->assertThrows(BadRequestException::class, fn() => $this->controller->addAgentConnectionDriveRoot($wholeAccount), 'the connection is released to a space');

        $this->driveReleasesService->inMemoryConnectionsService->releases = new AgentConnectionReleases();
        $responseDto = $this->controller->addAgentConnectionDriveRoot($wholeAccount);
        self::assertSame(['root', 'drive-1', 'drive-2'], $this->itemIdsOf($responseDto->driveRootRuleResolutions->getElements()[0]->resolvedItems), 'My Drive first');
        self::assertSame(2, $responseDto->driveRootRuleResolutions->getElements()[0]->resolvedDriveCount, 'shared drives only');

        $settingsRequest = new AdminAgentConnectionSettingsPostRequestDto();
        $settingsRequest->connectionId = self::CONNECTION_ID;
        $settingsRequest->visibility = AgentConnectionsService::VISIBILITY_AGENT_SPACE;
        $settingsRequest->targetAgentSpaceId = self::SPACE_A;
        $settingsRequest->sharedCapabilities = [AgentConnectionPermission::CAPABILITY_FILES];
        $this->addFilesPermission();
        $this->assertRefusedForRoot('Whole account', fn() => $this->controller->updateAgentConnectionSettings($settingsRequest), 'not shared with a space');
        $releaseRequest = new AdminAgentConnectionReleasePostRequestDto();
        $releaseRequest->connectionId = self::CONNECTION_ID;
        $releaseRequest->agentSpaceId = self::SPACE_A;
        $releaseRequest->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $this->assertRefusedForRoot('Whole account', fn() => $this->controller->releaseAgentConnection($releaseRequest), 'not shared with a space');
        self::assertSame([], $this->driveReleasesService->inMemoryConnectionsService->findWholeShareAgentSpaceIds($this->agentConnection), 'nothing was shared');

        $this->signInAs(self::MEMBER_ACCOUNT_ID);
        $this->assertThrows(NotFoundException::class, fn() => $this->controller->addAgentConnectionDriveRoot($this->ruleRootPostRequest(AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES)), 'a rule needs a manageable connection like an item');
    }

    public function testTheWholeMyDriveIsOneRuleRootOnlyWhileTheConnectionIsTheOwnersAloneByDefault(): void
    {
        $myDrive = $this->ruleRootPostRequest(AgentConnectionDriveRoot::KIND_MY_DRIVE);
        $this->assertRefusedForMyDrive(fn() => $this->controller->addAgentConnectionDriveRoot($myDrive), 'the space ' . self::SPACE_A);
        self::assertNull($this->driveReleasesService->findRuleRoot($this->agentConnection, AgentConnectionDriveRoot::KIND_MY_DRIVE), 'nothing stored');

        $this->driveReleasesService->inMemoryConnectionsService->releases = new AgentConnectionReleases();
        $responseDto = $this->controller->addAgentConnectionDriveRoot($myDrive);
        $myDriveRoot = $this->driveReleasesService->findRuleRoot($this->agentConnection, AgentConnectionDriveRoot::KIND_MY_DRIVE);
        self::assertNotNull($myDriveRoot);
        self::assertNull($myDriveRoot->itemId, 'a rule has no item: new folders in My Drive need no new root');
        self::assertSame('My Drive', $myDriveRoot->itemName);
        self::assertSame(['MY_DRIVE'], $this->agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE));
        $ruleResolution = $responseDto->driveRootRuleResolutions->getElements()[0];
        self::assertSame(['root'], $this->itemIdsOf($ruleResolution->resolvedItems), 'My Drive alone, no shared drive');
        self::assertSame(0, $ruleResolution->resolvedDriveCount);
        self::assertSame([], $responseDto->myDriveRootShareableAgentSpaceIds, 'no space by default');

        $settingsRequest = new AdminAgentConnectionSettingsPostRequestDto();
        $settingsRequest->connectionId = self::CONNECTION_ID;
        $settingsRequest->visibility = AgentConnectionsService::VISIBILITY_AGENT_SPACE;
        $settingsRequest->targetAgentSpaceId = self::SPACE_A;
        $settingsRequest->sharedCapabilities = [AgentConnectionPermission::CAPABILITY_FILES];
        $this->addFilesPermission();
        $this->assertRefusedForMyDrive(fn() => $this->controller->updateAgentConnectionSettings($settingsRequest), 'stays with the connection\'s owner');
        $releaseRequest = new AdminAgentConnectionReleasePostRequestDto();
        $releaseRequest->connectionId = self::CONNECTION_ID;
        $releaseRequest->agentSpaceId = self::SPACE_A;
        $releaseRequest->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $this->assertRefusedForMyDrive(fn() => $this->controller->releaseAgentConnection($releaseRequest), 'stays with the connection\'s owner');
        self::assertSame([], $this->driveReleasesService->inMemoryConnectionsService->findWholeShareAgentSpaceIds($this->agentConnection), 'nothing was shared');

        // a single folder of the same connection still goes to the team: no share of the whole drive
        $folderRootId = $this->addRoot('root-a');
        $this->controller->releaseAgentConnectionDriveRootToAgentSpace($this->releaseRequest($folderRootId, self::SPACE_B));
        self::assertSame(AgentConnectionsService::VISIBILITY_OWNER_ONLY, $this->driveReleasesService->inMemoryConnectionsService->getVisibility($this->agentConnection));
        self::assertSame(AgentConnectionDriveRoot::STATUS_ACTIVE, $this->driveReleasesService->findRuleRoot($this->agentConnection, AgentConnectionDriveRoot::KIND_MY_DRIVE)?->status, 'My Drive stays a root');

        $removeRequest = $this->rootItemRequest('');
        $removeRequest->rootKind = AgentConnectionDriveRoot::KIND_MY_DRIVE;
        $this->controller->removeAgentConnectionDriveRoot($removeRequest);
        self::assertSame([], $this->agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE));
    }

    public function testTheHostMayLetAShareKeepTheWholeMyDrive(): void
    {
        $agentConnectionsService = $this->driveReleasesService->inMemoryConnectionsService;
        $agentConnectionsService->myDriveRootShareableAgentSpaceIds = [self::SPACE_A];
        $responseDto = $this->controller->addAgentConnectionDriveRoot($this->ruleRootPostRequest(AgentConnectionDriveRoot::KIND_MY_DRIVE));
        self::assertSame(AgentConnectionDriveRoot::STATUS_ACTIVE, $this->driveReleasesService->findRuleRoot($this->agentConnection, AgentConnectionDriveRoot::KIND_MY_DRIVE)?->status, 'the share to space A is allowed by the host');
        self::assertSame([self::SPACE_A], $responseDto->myDriveRootShareableAgentSpaceIds, 'the screen learns where a share may keep it');

        $releaseRequest = new AdminAgentConnectionReleasePostRequestDto();
        $releaseRequest->connectionId = self::CONNECTION_ID;
        $releaseRequest->agentSpaceId = self::SPACE_B;
        $releaseRequest->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $this->addFilesPermission();
        $this->assertRefusedForMyDrive(fn() => $this->controller->releaseAgentConnection($releaseRequest), 'stays with the connection\'s owner');
        // the route answers the connection detail (read from the database): the service is the share itself, through
        // the share ceilings and the connection's own levels as any share
        $agentConnectionsService->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_AGENT_SPACE, self::OWNER_ACCOUNT_ID, self::SPACE_A, [AgentConnectionPermission::CAPABILITY_FILES]);
        self::assertSame([self::SPACE_A], $agentConnectionsService->findWholeShareAgentSpaceIds($this->agentConnection));
        $wholeShare = $agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_A);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $wholeShare?->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'the share ceiling of the default hook');
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $wholeShare?->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_MAIL), 'a capability not named is not shared');

        $agentConnectionsService->myDriveRootShareableAgentSpaceIds = [];
        $this->assertRefusedForMyDrive(fn() => $this->controller->releaseAgentConnection($releaseRequest), 'stays with the connection\'s owner');
    }

    public function testTheWholeAccountIsSharedAtConnectTimeNeitherAndTheMyDriveHookDoesNotOpenIt(): void
    {
        $agentConnectionsService = $this->driveReleasesService->inMemoryConnectionsService;
        $agentConnectionsService->releases = new AgentConnectionReleases();
        $this->addFilesPermission();
        $this->controller->addAgentConnectionDriveRoot($this->ruleRootPostRequest(AgentConnectionDriveRoot::KIND_WHOLE_ACCOUNT));
        // the host allows the whole My Drive in space A: the whole account (My Drive and every shared drive) still stays
        $agentConnectionsService->myDriveRootShareableAgentSpaceIds = [self::SPACE_A];

        $connectsService = new InMemoryPermissionsAgentConnectionConnectsService($agentConnectionsService);
        try {
            $connectsService->shareConnectionChosenAtConnectForTest($this->agentConnection, ['shareTargetAgentSpaceId' => self::SPACE_A, 'sharedCapabilities' => [AgentConnectionPermission::CAPABILITY_FILES]], [AgentConnectionPermission::CAPABILITY_FILES], self::OWNER_ACCOUNT_ID);
            self::fail('a share chosen at connect time is refused while the whole account is a root');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringStartsWith('Connected as "Team drive", but not shared:', $refused->getMessage());
            self::assertStringContainsString('"Whole account"', $refused->getMessage());
        }
        self::assertSame([], $agentConnectionsService->findWholeShareAgentSpaceIds($this->agentConnection), 'connected, not shared');
        $this->assertRefusedForRoot('Whole account', fn() => $agentConnectionsService->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_AGENT_SPACE, self::OWNER_ACCOUNT_ID, self::SPACE_A, [AgentConnectionPermission::CAPABILITY_FILES]), 'not shared with a space');

        // the service refuses the root itself on a shared connection, whichever caller asks
        $this->controller->removeAgentConnectionDriveRoot($this->ruleRootItemRequest(AgentConnectionDriveRoot::KIND_WHOLE_ACCOUNT));
        $agentConnectionsService->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_AGENT_SPACE, self::OWNER_ACCOUNT_ID, self::SPACE_A, [AgentConnectionPermission::CAPABILITY_FILES]);
        $this->assertRefusedForRoot('Whole account', fn() => $this->driveReleasesService->addRuleRoot($this->agentConnection, AgentConnectionDriveRoot::KIND_WHOLE_ACCOUNT, self::OWNER_ACCOUNT_ID, AgentConnectionDriveRoot::WAY_PERSON_ROOT), 'shared with a space');
    }

    public function testTheRealIdOfMyDrivesTopFolderIsNoFolderRootNoSettingsBoundaryAndNoReleaseBoundary(): void
    {
        $this->seedDriveWithRealMyDriveId();
        $agentConnectionsService = $this->driveReleasesService->inMemoryConnectionsService;
        $this->addFilesPermission();

        foreach (['0AMyDriveTop', 'root'] as $myDriveItemId) {
            $this->assertRefusedNaming(fn() => $this->controller->addAgentConnectionDriveRoot($this->rootPostRequest($myDriveItemId, AgentConnectionDriveRoot::WAY_PERSON_ROOT)), 'root kind MY_DRIVE', "the top folder of My Drive as $myDriveItemId");
        }
        // the connection is its owner's alone: the folder root is refused there too, the rule root is the way in
        $agentConnectionsService->releases = new AgentConnectionReleases();
        $this->assertRefusedNaming(fn() => $this->controller->addAgentConnectionDriveRoot($this->rootPostRequest('0AMyDriveTop', AgentConnectionDriveRoot::WAY_PERSON_ROOT)), 'is the whole "My Drive"', 'also on a connection its owner alone sees');
        self::assertSame([], $this->driveReleasesService->storedRoots, 'nothing stored');
        self::assertSame([], $this->agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER));
        $this->addRoot('mydrive-folder');
        self::assertSame(['mydrive-folder'], $this->agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER), 'a folder inside My Drive is a folder root');

        // a FOLDER boundary line the settings add
        $settingsRequest = new AdminAgentConnectionSettingsPostRequestDto();
        $settingsRequest->connectionId = self::CONNECTION_ID;
        $settingsRequest->scopeBoundaries = $this->folderBoundaries('mydrive-folder', '0AMyDriveTop');
        $this->assertRefusedNaming(fn() => $this->controller->updateAgentConnectionSettings($settingsRequest), 'is the whole "My Drive"', 'a settings boundary of the top folder');
        self::assertSame(['mydrive-folder'], $this->agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER), 'the boundaries stay as stored');
        $agentConnectionsService->requireScopeBoundariesWithoutWholeMyDrive($this->agentConnection, $this->folderBoundaries('mydrive-folder', 'shared-1'));

        // a FOLDER boundary line of a release
        $releaseRequest = new AdminAgentConnectionReleasePostRequestDto();
        $releaseRequest->connectionId = self::CONNECTION_ID;
        $releaseRequest->agentSpaceId = self::SPACE_B;
        $releaseRequest->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $releaseRequest->scopeBoundaries = $this->folderBoundaries('0AMyDriveTop');
        $this->assertRefusedNaming(fn() => $this->controller->releaseAgentConnection($releaseRequest), 'is the whole "My Drive"', 'a release boundary of the top folder');
        self::assertSame([], $agentConnectionsService->findWholeShareAgentSpaceIds($this->agentConnection), 'nothing was released');
        $agentConnectionRelease = $agentConnectionsService->releaseToAgentSpace($this->agentConnection, self::SPACE_B, $releaseRequest->capabilityCeilings, self::OWNER_ACCOUNT_ID, $this->folderBoundaries('mydrive-folder'));
        self::assertSame(['mydrive-folder'], $agentConnectionRelease->scopeBoundaries?->getValuesOfKind(AgentConnectionScopeBoundary::KIND_FOLDER), 'the service stores the boundaries of the release');
    }

    public function testTheIdOfMyDriveIsReadOncePerConnectionAndAnUnansweredIdRefusesTheFolder(): void
    {
        $this->seedDriveWithRealMyDriveId();
        /** @var AgentConnectionDriveRootRulesService $agentConnectionDriveRootRulesService */
        $agentConnectionDriveRootRulesService = \DDD\Infrastructure\Services\DDDService::instance()->getService(AgentConnectionDriveRootRulesService::class);
        self::assertSame('0AMyDriveTop', $agentConnectionDriveRootRulesService->findMyDriveItemIdOfConnection($this->agentConnection));
        FakeAgentConnectionAdapter::reset();
        self::assertSame('0AMyDriveTop', $agentConnectionDriveRootRulesService->findMyDriveItemIdOfConnection($this->agentConnection), 'remembered per connection');
        $agentConnectionDriveRootRulesService->forgetResolutions($this->agentConnection);

        // the provider answers no top folder: a folder without a parent cannot be checked and is refused (fail closed)
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'orphan-folder', 'name' => 'Shared without parent', 'mimeType' => 'application/vnd.google-apps.folder', 'version' => '1'],
            ['id' => 'child-folder', 'name' => 'Inside', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['orphan-folder'], 'version' => '1'],
        ]]]);
        $this->addFilesPermission();
        $this->assertRefusedNaming(fn() => $this->controller->addAgentConnectionDriveRoot($this->rootPostRequest('orphan-folder', AgentConnectionDriveRoot::WAY_PERSON_ROOT)), 'could not be checked', 'the provider did not answer the top folder');
        self::assertSame(['child-folder'], array_keys($this->rootsByItemId($this->controller->addAgentConnectionDriveRoot($this->rootPostRequest('child-folder', AgentConnectionDriveRoot::WAY_PERSON_ROOT)))), 'a folder with a parent is never the top folder: no second read');
        $releaseCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $this->assertRefusedNaming(fn() => $this->driveReleasesService->inMemoryConnectionsService->releaseToAgentSpace($this->agentConnection, self::SPACE_B, $releaseCeilings, self::OWNER_ACCOUNT_ID, $this->folderBoundaries('child-folder')), 'could not be checked', 'a release boundary is refused while the id is unknown');
    }

    public function testNoRuleRootOnAConnectionThatIsNoDrive(): void
    {
        $this->controller->isDrive = false;
        $this->assertThrows(BadRequestException::class, fn() => $this->controller->addAgentConnectionDriveRoot($this->ruleRootPostRequest(AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES)), 'not supported');
        self::assertSame([], $this->driveReleasesService->storedRoots);
    }

    public function testAnItemRootNeedsItsItemAndAnUnknownKindIsRefused(): void
    {
        $withoutItem = $this->rootPostRequest(' ', AgentConnectionDriveRoot::WAY_PERSON_ROOT);
        $this->assertThrows(BadRequestException::class, fn() => $this->controller->addAgentConnectionDriveRoot($withoutItem), 'a folder root without its item');
        $unknownKind = $this->rootPostRequest('root-a', AgentConnectionDriveRoot::WAY_PERSON_ROOT);
        $unknownKind->rootKind = 'EVERYTHING_ELSE';
        $this->assertThrows(BadRequestException::class, fn() => $this->controller->addAgentConnectionDriveRoot($unknownKind), 'an unknown kind');
        $folderKind = $this->rootPostRequest('root-a', AgentConnectionDriveRoot::WAY_PERSON_ROOT);
        $folderKind->rootKind = AdminAgentConnectionDriveRootPostRequestDto::ROOT_KIND_FOLDER;
        self::assertArrayHasKey('root-a', $this->rootsByItemId($this->controller->addAgentConnectionDriveRoot($folderKind)), 'FOLDER is the kind of an item');
    }

    public function testTheItemsToPickAreListedPerSectionAndAFolderIdWinsOverTheSection(): void
    {
        $itemsRequest = new AdminAgentConnectionDriveItemsGetRequestDto();
        $itemsRequest->connectionId = self::CONNECTION_ID;
        self::assertSame(AdminAgentConnectionDriveItemsGetRequestDto::SECTION_MY_DRIVE, $itemsRequest->section, 'a caller that names no section gets the own drive, as before');
        self::assertSame(['root-a', 'root-b', 'loose-file'], $this->pickableItemIdsOf($itemsRequest), 'the top of the own drive');

        $itemsRequest->section = AdminAgentConnectionDriveItemsGetRequestDto::SECTION_SHARED_DRIVES;
        $sharedDrives = $this->controller->listAgentConnectionDriveItems($itemsRequest)->driveItems;
        self::assertSame(['Marketing drive', 'Sales drive'], array_map(static fn($driveItem): string => (string)$driveItem->name, array_values($sharedDrives->getElements())), 'the shared drives themselves, by name');
        foreach ($sharedDrives->getElements() as $sharedDrive) {
            self::assertSame($sharedDrive->itemId, $sharedDrive->driveId, 'a shared drive is the item whose id is its drive id');
            self::assertTrue($sharedDrive->isFolder());
            self::assertSame(AgentConnectionDriveRoot::KIND_SHARED_DRIVE, AgentConnectionDriveRoot::kindOfDriveItem($sharedDrive));
        }
        self::assertNull($sharedDrives->nextPageToken);

        $itemsRequest->section = AdminAgentConnectionDriveItemsGetRequestDto::SECTION_SHARED_WITH_ME;
        self::assertSame(['shared-1'], $this->pickableItemIdsOf($itemsRequest), 'the folders shared with the account; a shared file is no root to pick');

        $itemsRequest->section = AdminAgentConnectionDriveItemsGetRequestDto::SECTION_SHARED_WITH_ME;
        $itemsRequest->folderId = 'drive-1';
        self::assertSame(['drive-1-folder'], $this->pickableItemIdsOf($itemsRequest), 'inside a shared drive: the folder id is listed, the section is not read');

        $itemsRequest->folderId = null;
        $itemsRequest->section = 'TRASH';
        $this->assertThrows(BadRequestException::class, fn() => $this->controller->listAgentConnectionDriveItems($itemsRequest), 'an unknown section');
        self::assertCount(0, $this->driveReleasesService->storedRoots, 'listing stores nothing');
    }

    public function testASharedDriveOfTheSharedDrivesSectionIsAttachedAsAWhole(): void
    {
        $sharedDriveRootId = $this->addRoot('drive-2');
        $responseDto = $this->controller->listAgentConnectionDriveRoots($this->rootsRequest());
        self::assertSame($sharedDriveRootId, $this->rootsByItemId($responseDto)['drive-2']->id);
        self::assertSame(AgentConnectionDriveRoot::KIND_SHARED_DRIVE, $this->rootsByItemId($responseDto)['drive-2']->rootKind);
        self::assertSame(['drive-2'], $this->agentConnection->getScopeBoundaryValues('FOLDER'));
    }

    public function testAReleaseOfARootIsListedPerRootAndTakenBackAndTheRootFollowsTheConnectionAgain(): void
    {
        $rootId = $this->addRoot('root-a');
        $otherRootId = $this->addRoot('root-b');
        $this->controller->releaseAgentConnectionDriveRootToAgentSpace($this->releaseRequest($rootId, self::SPACE_A));
        $this->controller->releaseAgentConnectionDriveRootToAgentSpace($this->releaseRequest($otherRootId, self::SPACE_B));

        $releasesRequest = new AdminAgentConnectionDriveRootReleasesGetRequestDto();
        $releasesRequest->driveRootId = $rootId;
        $releasesOfRoot = $this->controller->listAgentConnectionDriveRootReleases($releasesRequest)->driveRootReleases->getElements();
        self::assertCount(1, $releasesOfRoot, 'only the releases of the named root');
        $driveRootRelease = array_values($releasesOfRoot)[0];
        self::assertSame(self::SPACE_A, $driveRootRelease->agentSpaceId);

        $revokeRequest = new AdminAgentConnectionDriveRootReleaseRevokePostRequestDto();
        $revokeRequest->driveRootReleaseId = $driveRootRelease->id;
        $afterRevoke = $this->controller->revokeAgentConnectionDriveRootRelease($revokeRequest);
        self::assertSame('Release taken back.', $afterRevoke->note);
        self::assertCount(2, $afterRevoke->driveRootReleases->getElements(), 'the revoked release stays in the answer');
        self::assertTrue($this->rootsByItemId($afterRevoke)['root-a']->restrictedToAgentSpaces, 'released to no space: the owner alone');
        $releasesRequest->includeRevoked = false;
        self::assertCount(0, $this->controller->listAgentConnectionDriveRootReleases($releasesRequest)->driveRootReleases->getElements());

        $afterFollow = $this->controller->followAgentConnectionSharingWithDriveRoot($this->rootIdRequest($rootId));
        self::assertFalse($this->rootsByItemId($afterFollow)['root-a']->restrictedToAgentSpaces);
        $afterRestrict = $this->controller->restrictAgentConnectionDriveRootToAgentSpaces($this->rootIdRequest($rootId));
        self::assertTrue($this->rootsByItemId($afterRestrict)['root-a']->restrictedToAgentSpaces);
    }

    public function testAStrangerReadsNothingAndAMemberOfAReleasedSpaceReadsButChangesNothing(): void
    {
        $rootId = $this->addRoot('root-a');
        $this->signInAs(self::STRANGER_ACCOUNT_ID);
        $this->assertThrows(NotFoundException::class, fn() => $this->controller->listAgentConnectionDriveRoots($this->rootsRequest()), 'a stranger does not learn that the connection exists');
        $releasesRequest = new AdminAgentConnectionDriveRootReleasesGetRequestDto();
        $releasesRequest->driveRootId = $rootId;
        $this->assertThrows(NotFoundException::class, fn() => $this->controller->listAgentConnectionDriveRootReleases($releasesRequest), 'nor the releases of its roots');

        $this->signInAs(self::MEMBER_ACCOUNT_ID);
        self::assertSame(['root-a'], array_keys($this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()))));
        self::assertSame([], $this->controller->listAgentConnectionDriveRoots($this->rootsRequest())->releasableAgentSpaceIds, 'a reader may release to no space');
        self::assertCount(0, $this->controller->listAgentConnectionDriveRootReleases($releasesRequest)->driveRootReleases->getElements());
        $itemsRequest = new AdminAgentConnectionDriveItemsGetRequestDto();
        $itemsRequest->connectionId = self::CONNECTION_ID;
        $sharedDrivesRequest = new AdminAgentConnectionDriveItemsGetRequestDto();
        $sharedDrivesRequest->connectionId = self::CONNECTION_ID;
        $sharedDrivesRequest->section = AdminAgentConnectionDriveItemsGetRequestDto::SECTION_SHARED_DRIVES;
        $sharedWithMeRequest = new AdminAgentConnectionDriveItemsGetRequestDto();
        $sharedWithMeRequest->connectionId = self::CONNECTION_ID;
        $sharedWithMeRequest->section = AdminAgentConnectionDriveItemsGetRequestDto::SECTION_SHARED_WITH_ME;
        $searchRequest = new AdminAgentConnectionDriveItemsSearchGetRequestDto();
        $searchRequest->connectionId = self::CONNECTION_ID;
        $searchRequest->query = 'marketing';
        $writesOfAManager = [
            'items to pick' => fn() => $this->controller->listAgentConnectionDriveItems($itemsRequest),
            'shared drives to pick' => fn() => $this->controller->listAgentConnectionDriveItems($sharedDrivesRequest),
            'shared folders to pick' => fn() => $this->controller->listAgentConnectionDriveItems($sharedWithMeRequest),
            'search' => fn() => $this->controller->searchAgentConnectionDriveItems($searchRequest),
            'add' => fn() => $this->controller->addAgentConnectionDriveRoot($this->rootPostRequest('root-b', AgentConnectionDriveRoot::WAY_PERSON_ROOT)),
            'remove' => fn() => $this->controller->removeAgentConnectionDriveRoot($this->rootItemRequest('root-a')),
            'check' => fn() => $this->controller->checkAgentConnectionDriveRoots($this->rootsRequest()),
            'release to a space' => fn() => $this->controller->releaseAgentConnectionDriveRootToAgentSpace($this->releaseRequest($rootId, self::SPACE_A)),
            'restrict' => fn() => $this->controller->restrictAgentConnectionDriveRootToAgentSpaces($this->rootIdRequest($rootId)),
            'follow the connection' => fn() => $this->controller->followAgentConnectionSharingWithDriveRoot($this->rootIdRequest($rootId)),
        ];
        foreach ($writesOfAManager as $routeName => $callRoute) {
            $this->assertThrows(ForbiddenException::class, $callRoute, $routeName . ': only who manages the connection');
        }
        self::assertSame(['root-a'], $this->agentConnection->getScopeBoundaryValues('FOLDER'), 'nothing changed');
        self::assertCount(0, $this->driveReleasesService->storedRootReleases);
    }

    public function testTheOwnerWithoutTheRightToManageOwnConnectionsChangesNothing(): void
    {
        $this->controller->holdsOwnConnectionsRight = false;
        $this->assertThrows(ForbiddenException::class, fn() => $this->controller->addAgentConnectionDriveRoot($this->rootPostRequest('root-a', AgentConnectionDriveRoot::WAY_PERSON_ROOT)), 'the right to manage own connections is needed');
        self::assertCount(0, $this->controller->listAgentConnectionDriveRoots($this->rootsRequest())->driveRoots->getElements(), 'reading stays');
    }

    public function testAssignDiscoverAndARootOfTheOwnIdentityNeedTheSystemRight(): void
    {
        foreach ([
            'assign' => fn() => $this->controller->assignAgentConnectionDriveRoot($this->rootItemRequest('shared-1')),
            'discover' => fn() => $this->controller->discoverAgentConnectionDriveItems($this->rootsRequest()),
            'add as own identity' => fn() => $this->controller->addAgentConnectionDriveRoot($this->rootPostRequest('root-a', AgentConnectionDriveRoot::WAY_OWN_IDENTITY)),
        ] as $routeName => $callRoute) {
            $this->assertThrows(ForbiddenException::class, $callRoute, $routeName . ': the system right');
        }
        self::assertCount(0, $this->driveReleasesService->storedRoots);
        $this->assertThrows(BadRequestException::class, fn() => $this->controller->addAgentConnectionDriveRoot($this->rootPostRequest('root-a', AgentConnectionDriveRoot::WAY_RELEASED_TO_AGENT)), 'a release to the agent is no way of the add route');
    }

    public function testAReleaseOfARootIsTakenBackOnlyByThePersonWhoMadeItOrWithTheSystemRight(): void
    {
        $rootId = $this->addRoot('root-a');
        $this->controller->releaseAgentConnectionDriveRootToAgentSpace($this->releaseRequest($rootId, self::SPACE_A));
        $driveRootRelease = $this->driveReleasesService->storedRootReleases[0];
        $revokeRequest = new AdminAgentConnectionDriveRootReleaseRevokePostRequestDto();
        $revokeRequest->driveRootReleaseId = $driveRootRelease->id;

        $this->signInAs(self::STRANGER_ACCOUNT_ID);
        $this->assertThrows(NotFoundException::class, fn() => $this->controller->revokeAgentConnectionDriveRootRelease($revokeRequest), 'no reader of the connection');
        $this->signInAs(self::MEMBER_ACCOUNT_ID);
        $this->assertThrows(AgentConnectionRefusedException::class, fn() => $this->controller->revokeAgentConnectionDriveRootRelease($revokeRequest), 'a reader who did not release it');
        self::assertTrue($driveRootRelease->isActive());
        $this->controller->holdsSystemRight = true;
        $this->controller->revokeAgentConnectionDriveRootRelease($revokeRequest);
        self::assertSame(self::MEMBER_ACCOUNT_ID, $driveRootRelease->revokedByAccountId, 'the system right takes it back');

        $unknownRelease = new AdminAgentConnectionDriveRootReleaseRevokePostRequestDto();
        $unknownRelease->driveRootReleaseId = 999;
        $this->assertThrows(NotFoundException::class, fn() => $this->controller->revokeAgentConnectionDriveRootRelease($unknownRelease), 'an unknown release');
        $this->assertThrows(NotFoundException::class, fn() => $this->controller->followAgentConnectionSharingWithDriveRoot($this->rootIdRequest(999)), 'an unknown root');
    }

    public function testTheOwnerSetsTheLevelOfAPlaceAndTheAnswerNamesTheEffectiveLevel(): void
    {
        $this->addFilesPermission(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL);
        $rootId = $this->addRoot('root-a');
        $this->addRoot('root-b');
        $answer = $this->controller->listAgentConnectionDriveRoots($this->rootsRequest());
        self::assertTrue($answer->placeFilesLevelsAvailable);
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, $answer->connectionFilesLevel);
        self::assertNull($this->rootsByItemId($answer)['root-a']->filesLevel, 'a new place is as its connection');
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, $this->rootsByItemId($answer)['root-a']->effectiveFilesLevel);
        self::assertTrue($this->rootsByItemId($answer)['root-a']->writesNeedConsent, 'below SEND_BY_RULE every write asks');
        self::assertTrue($this->rootsByItemId($answer)['root-a']->deletesNeedConsent);

        $afterRead = $this->controller->setAgentConnectionDriveRootFilesLevel($this->filesLevelRequest($rootId, 'READ'));
        self::assertSame('Level of the place changed.', $afterRead->note);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->rootsByItemId($afterRead)['root-a']->filesLevel);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->rootsByItemId($afterRead)['root-a']->effectiveFilesLevel);
        self::assertNull($this->rootsByItemId($afterRead)['root-a']->writesNeedConsent, 'a read-only place: the agent does not write there');
        self::assertNull($this->rootsByItemId($afterRead)['root-a']->deletesNeedConsent);
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, $this->rootsByItemId($afterRead)['root-b']->effectiveFilesLevel, 'the other place is untouched');

        $afterConsent = $this->controller->setAgentConnectionDriveRootFilesLevel($this->filesLevelRequest($rootId, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL));
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, $this->rootsByItemId($afterConsent)['root-a']->effectiveFilesLevel, 'with consent: every write the connection allows, a delete included');

        $afterInherit = $this->controller->setAgentConnectionDriveRootFilesLevel($this->filesLevelRequest($rootId, null));
        self::assertNull($this->rootsByItemId($afterInherit)['root-a']->filesLevel);
    }

    public function testALevelAboveTheConnectionOrAnUnknownLevelIsRefused(): void
    {
        $this->addFilesPermission(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $rootId = $this->addRoot('root-a');
        $this->assertRefusedNaming(fn() => $this->controller->setAgentConnectionDriveRootFilesLevel($this->filesLevelRequest($rootId, AgentConnectionPermission::LEVEL_SEND_BY_RULE)), 'a place is never above its connection', 'without consent needs the connection at SEND_BY_RULE');
        $this->assertRefusedNaming(fn() => $this->controller->setAgentConnectionDriveRootFilesLevel($this->filesLevelRequest($rootId, 'DRAFT')), 'filesLevel: one of READ, WRITE_WITH_APPROVAL, SEND_BY_RULE', 'three levels per place');
        self::assertNull($this->rootsByItemId($this->controller->listAgentConnectionDriveRoots($this->rootsRequest()))['root-a']->filesLevel, 'nothing stored');
    }

    public function testOnlyWhoManagesTheConnectionSetsALevel(): void
    {
        $this->addFilesPermission(AgentConnectionPermission::LEVEL_SEND_BY_RULE);
        $rootId = $this->addRoot('root-a');
        $this->signInAs(self::MEMBER_ACCOUNT_ID);
        $this->assertThrows(ForbiddenException::class, fn() => $this->controller->setAgentConnectionDriveRootFilesLevel($this->filesLevelRequest($rootId, 'READ')), 'a reader of the connection');
        $this->signInAs(self::STRANGER_ACCOUNT_ID);
        $this->assertThrows(NotFoundException::class, fn() => $this->controller->setAgentConnectionDriveRootFilesLevel($this->filesLevelRequest($rootId, 'READ')), 'a stranger');
        $this->signInAs(self::OWNER_ACCOUNT_ID);
        $this->controller->holdsOwnConnectionsRight = false;
        $this->assertThrows(ForbiddenException::class, fn() => $this->controller->setAgentConnectionDriveRootFilesLevel($this->filesLevelRequest($rootId, 'READ')), 'the owner without the right to manage own connections');
        $this->assertThrows(NotFoundException::class, fn() => $this->controller->setAgentConnectionDriveRootFilesLevel($this->filesLevelRequest(999, 'READ')), 'an unknown place');
        self::assertNull($this->driveReleasesService->storedRoots[0]->filesLevel);
    }

    public function testBeforeTheDatabaseUpdateEveryPlaceIsAsItsConnectionAndTheWriteAnswersAConflict(): void
    {
        $this->addFilesPermission(AgentConnectionPermission::LEVEL_SEND_BY_RULE);
        $rootId = $this->addRoot('root-a');
        $this->driveRootSchemaService->isColumnPresent = false;
        $this->driveRootSchemaService->forgetProbedSchema();
        $answer = $this->controller->listAgentConnectionDriveRoots($this->rootsRequest());
        self::assertFalse($answer->placeFilesLevelsAvailable);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $this->rootsByItemId($answer)['root-a']->effectiveFilesLevel);
        self::assertFalse($this->rootsByItemId($answer)['root-a']->writesNeedConsent, 'the connection\'s rule: writes without asking');
        self::assertTrue($this->rootsByItemId($answer)['root-a']->deletesNeedConsent, 'the connection\'s rule: a delete asks');
        $this->assertThrows(ConflictException::class, fn() => $this->controller->setAgentConnectionDriveRootFilesLevel($this->filesLevelRequest($rootId, 'READ')), '409, no 500');
    }

    protected function filesLevelRequest(int $driveRootId, ?string $filesLevel): AdminAgentConnectionDriveRootFilesLevelPostRequestDto
    {
        $filesLevelRequest = new AdminAgentConnectionDriveRootFilesLevelPostRequestDto();
        $filesLevelRequest->driveRootId = $driveRootId;
        $filesLevelRequest->filesLevel = $filesLevel;
        return $filesLevelRequest;
    }

    protected function signInAs(int $accountId): void
    {
        $account = new Account();
        $account->id = $accountId;
        $this->controller->signedInAccount = $account;
    }

    /** @return string[] the ids of the items the picker is answered */
    protected function pickableItemIdsOf(AdminAgentConnectionDriveItemsGetRequestDto $itemsRequest): array
    {
        $itemIds = [];
        foreach ($this->controller->listAgentConnectionDriveItems($itemsRequest)->driveItems->getElements() as $driveItem) {
            $itemIds[] = (string)$driveItem->itemId;
        }
        return $itemIds;
    }

    /** @return int the id of the root's row */
    protected function addRoot(string $itemId): int
    {
        $responseDto = $this->controller->addAgentConnectionDriveRoot($this->rootPostRequest($itemId, AgentConnectionDriveRoot::WAY_PERSON_ROOT));
        return $this->rootsByItemId($responseDto)[$itemId]->id;
    }

    protected function mainRequest(int $agentSpaceId, bool $isMain): AdminAgentConnectionMainPostRequestDto
    {
        $requestDto = new AdminAgentConnectionMainPostRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $requestDto->agentSpaceId = $agentSpaceId;
        $requestDto->capability = AgentConnectionPermission::CAPABILITY_FILES;
        $requestDto->isMain = $isMain;
        return $requestDto;
    }

    protected function rootsRequest(): AdminAgentConnectionDriveRootsGetRequestDto
    {
        $requestDto = new AdminAgentConnectionDriveRootsGetRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        return $requestDto;
    }

    protected function rootPostRequest(string $itemId, string $releaseWay): AdminAgentConnectionDriveRootPostRequestDto
    {
        $requestDto = new AdminAgentConnectionDriveRootPostRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $requestDto->itemId = $itemId;
        $requestDto->releaseWay = $releaseWay;
        return $requestDto;
    }

    protected function rootItemRequest(string $itemId): AdminAgentConnectionDriveRootItemPostRequestDto
    {
        $requestDto = new AdminAgentConnectionDriveRootItemPostRequestDto();
        $requestDto->connectionId = self::CONNECTION_ID;
        $requestDto->itemId = $itemId;
        return $requestDto;
    }

    protected function rootIdRequest(int $driveRootId): AdminAgentConnectionDriveRootRevokePostRequestDto
    {
        $requestDto = new AdminAgentConnectionDriveRootRevokePostRequestDto();
        $requestDto->driveRootId = $driveRootId;
        return $requestDto;
    }

    protected function releaseRequest(int $driveRootId, int $agentSpaceId): AdminAgentConnectionDriveRootReleasePostRequestDto
    {
        $requestDto = new AdminAgentConnectionDriveRootReleasePostRequestDto();
        $requestDto->driveRootId = $driveRootId;
        $requestDto->agentSpaceId = $agentSpaceId;
        return $requestDto;
    }

    protected function ruleRootPostRequest(string $ruleKind): AdminAgentConnectionDriveRootPostRequestDto
    {
        $requestDto = $this->rootPostRequest('', AgentConnectionDriveRoot::WAY_PERSON_ROOT);
        $requestDto->rootKind = $ruleKind;
        return $requestDto;
    }

    /** @return string[] */
    protected function itemIdsOf(?AgentConnectionDriveItems $driveItems): array
    {
        $itemIds = [];
        foreach ($driveItems?->getElements() ?? [] as $driveItem) {
            $itemIds[] = $driveItem->itemId;
        }
        return $itemIds;
    }

    /** @return array<string, AgentConnectionDriveRoot> */
    protected function rootsByItemId(AdminAgentConnectionDriveRootsGetResponseDto $responseDto): array
    {
        $rootsByItemId = [];
        foreach ($responseDto->driveRoots->getElements() as $agentConnectionDriveRoot) {
            $rootsByItemId[(string)$agentConnectionDriveRoot->itemId] = $agentConnectionDriveRoot;
        }
        return $rootsByItemId;
    }

    /**
     * @param \DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabel[] $labels
     * @return string[]
     */
    protected function labelsOf(array $labels): array
    {
        $labelTexts = [];
        foreach ($labels as $label) {
            $labelTexts[] = $label->label;
        }
        sort($labelTexts);
        return $labelTexts;
    }

    /** A drive world whose top folder of My Drive carries its real id (the provider's answer for `root`) */
    protected function seedDriveWithRealMyDriveId(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['myDriveItemId' => '0AMyDriveTop', 'items' => [
            ['id' => '0AMyDriveTop', 'name' => 'My Drive', 'mimeType' => 'application/vnd.google-apps.folder', 'version' => '1'],
            ['id' => 'mydrive-folder', 'name' => 'Plans', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['0AMyDriveTop'], 'version' => '1'],
            ['id' => 'shared-1', 'name' => 'Shared in', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['elsewhere'], 'version' => '1', 'sharedWithMe' => true],
        ]]]);
    }

    protected function folderBoundaries(string ...$folderItemIds): AgentConnectionScopeBoundaries
    {
        $scopeBoundaries = new AgentConnectionScopeBoundaries();
        foreach ($folderItemIds as $folderItemId) {
            $scopeBoundaries = $scopeBoundaries->withBoundary(AgentConnectionScopeBoundary::KIND_FOLDER, $folderItemId, true);
        }
        return $scopeBoundaries;
    }

    protected function ruleRootItemRequest(string $ruleKind): AdminAgentConnectionDriveRootItemPostRequestDto
    {
        $requestDto = $this->rootItemRequest('');
        $requestDto->rootKind = $ruleKind;
        return $requestDto;
    }

    /** A refusal of the service whose text names `$expectedText` */
    protected function assertRefusedNaming(callable $callRoute, string $expectedText, string $message): void
    {
        try {
            $callRoute();
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString($expectedText, $refused->getMessage(), $message);
            return;
        }
        self::fail($message . ': not refused');
    }

    /** A refusal because of a root that stays with the owner (`$rootName` quoted), its text naming `$expectedText` */
    protected function assertRefusedForRoot(string $rootName, callable $callRoute, string $expectedText): void
    {
        $this->assertRefusedNaming($callRoute, '"' . $rootName . '"', 'names the root');
        try {
            $callRoute();
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString($expectedText, $refused->getMessage());
        }
    }

    /** A refusal because of the whole My Drive root, its text naming `$expectedText` */
    protected function assertRefusedForMyDrive(callable $callRoute, string $expectedText): void
    {
        try {
            $callRoute();
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('"My Drive"', $refused->getMessage());
            self::assertStringContainsString($expectedText, $refused->getMessage());
            return;
        }
        self::fail('not refused for the whole My Drive');
    }

    protected function addFilesPermission(string $filesLevel = AgentConnectionPermission::LEVEL_READ): void
    {
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_FILES;
        $agentConnectionPermission->level = $filesLevel;
        $this->driveReleasesService->inMemoryConnectionsService->permissions->add($agentConnectionPermission);
    }

    /** @param class-string<Throwable> $expectedClass */
    protected function assertThrows(string $expectedClass, callable $callRoute, string $message): void
    {
        try {
            $callRoute();
        } catch (Throwable $thrown) {
            self::assertSame($expectedClass, $thrown::class, $message . ' — ' . $thrown->getMessage());
            return;
        }
        self::fail($message . ': nothing was thrown');
    }
}
