<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChanges;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionLevelName;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionProfile;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionRow;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPurposePreset;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionReadBoundary;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveReleasesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionChangesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionProfilesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionSettingsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionsSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionPermissionsTrait;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPermissionChangesGetRequestDto;
use DDD\Tests\Agents\Support\Connections\FakeOnlyAgentConnectionAdaptersService;
use DDD\Tests\Agents\Support\Connections\FixturePermissionsSchemaService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDriveReleasesService;
use DDD\Tests\Agents\Support\Connections\InMemoryPermissionChangesService;
use DDD\Tests\Agents\Support\Connections\PermissionsAgentConnectionsService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The views of the permissions management beside the profile (since the permissions release): the presets page, what
 * the agent may read in a place ("narrow the reading": the boundary of the connection or of its release, its choices
 * from the provider, the history entry and its revert), the history's filters and export, and the table "which
 * connection does the agent take" per space.
 */
class AgentConnectionPermissionsViewsTest extends IntegrationTestCase
{
    protected const int OWNER_ACCOUNT_ID = 7;
    protected const int TEAM_SPACE_ID = 2;
    protected const int PERSONAL_CONNECTION_ID = 61;
    protected const int AGENT_CONNECTION_ID = 62;

    protected PermissionsAgentConnectionsService $agentConnectionsService;

    protected InMemoryPermissionChangesService $permissionChangesService;

    protected AgentConnection $personalConnection;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        $this->agentConnectionsService = new PermissionsAgentConnectionsService();
        $this->permissionChangesService = new InMemoryPermissionChangesService();
        $permissionsSchemaService = new FixturePermissionsSchemaService();
        $permissionsSchemaService->isSchemaPresent = true;
        $this->replaceService(AgentConnectionsService::class, $this->agentConnectionsService);
        $this->replaceService(AgentConnectionPermissionChangesService::class, $this->permissionChangesService);
        $this->replaceService(AgentConnectionPermissionsSchemaService::class, $permissionsSchemaService);
        $this->replaceService(AgentConnectionAdaptersService::class, new FakeOnlyAgentConnectionAdaptersService());
        $this->personalConnection = $this->buildConnection(self::PERSONAL_CONNECTION_ID, AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, AgentConnection::PURPOSE_PERSONAL);
        $this->agentConnection = $this->buildConnection(self::AGENT_CONNECTION_ID, AgentConnection::OWNERSHIP_AGENT_OWNED, AgentConnection::PURPOSE_AGENT);
        $this->agentConnectionsService->shareableAgentSpaceIds = [self::TEAM_SPACE_ID];
        $this->agentConnectionsService->memberAgentSpaceIdsByAccountId = [self::OWNER_ACCOUNT_ID => [self::TEAM_SPACE_ID]];
        foreach ([self::PERSONAL_CONNECTION_ID, self::AGENT_CONNECTION_ID] as $agentConnectionId) {
            $this->agentConnectionsService->addPermission($agentConnectionId, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
            $this->agentConnectionsService->addPermission($agentConnectionId, AgentConnectionPermission::CAPABILITY_CALENDAR, AgentConnectionPermission::LEVEL_READ);
        }
        FakeAgentConnectionAdapter::reset();
    }

    protected function onTearDown(): void
    {
        FakeAgentConnectionAdapter::reset();
    }

    public function testThePresetsPageShowsEveryPurposeWithALevelPerCapabilityAndTheLevelNamesPerCapability(): void
    {
        $presets = $this->getProfilesService()->buildPresets();
        self::assertSame(AgentConnection::PURPOSES, array_map(static fn(AgentConnectionPurposePreset $purposePreset): string => $purposePreset->purpose, $presets));
        $agentPreset = $presets[array_search(AgentConnection::PURPOSE_AGENT, AgentConnection::PURPOSES, true)];
        self::assertSame(AgentConnectionPurposePreset::PLACES_SHAREABLE_SPACES, $agentPreset->places);
        self::assertSame(AgentConnectionPurposePreset::MAIN_ALWAYS, $agentPreset->becomesMain);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $agentPreset->levels->getLevelOf(AgentConnectionPermission::CAPABILITY_MAIL));
        self::assertCount(count(AgentConnectionPermissionProfilesService::PRESET_CAPABILITIES), $agentPreset->levels->getElements(), 'a level for every capability the page shows');
        $personalPreset = $presets[array_search(AgentConnection::PURPOSE_PERSONAL, AgentConnection::PURPOSES, true)];
        self::assertSame(AgentConnectionPurposePreset::PLACES_NONE, $personalPreset->places);
        self::assertTrue($personalPreset->ownerRequestAllowed);

        $levelNames = AgentConnectionLevelName::buildAll();
        self::assertCount(count(AgentConnectionPermission::CAPABILITIES) * count(AgentConnectionPermission::LEVELS), $levelNames);
        $calendarSend = array_values(array_filter($levelNames, static fn(AgentConnectionLevelName $levelName): bool
            => $levelName->capability === AgentConnectionPermission::CAPABILITY_CALENDAR && $levelName->level === AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL))[0];
        self::assertSame('invite with approval', $calendarSend->label);
    }

    public function testEveryCapabilityWithABoundaryMapsToOneKindAndMessagingHasNone(): void
    {
        self::assertSame(AgentConnectionScopeBoundary::KIND_LABEL, AgentConnectionReadBoundary::kindOfCapability(AgentConnectionPermission::CAPABILITY_MAIL));
        self::assertSame(AgentConnectionScopeBoundary::KIND_CALENDAR, AgentConnectionReadBoundary::kindOfCapability(AgentConnectionPermission::CAPABILITY_CALENDAR));
        self::assertSame(AgentConnectionScopeBoundary::KIND_CONTACT_LABEL, AgentConnectionReadBoundary::kindOfCapability(AgentConnectionPermission::CAPABILITY_CONTACTS));
        self::assertSame(AgentConnectionScopeBoundary::KIND_FOLDER, AgentConnectionReadBoundary::kindOfCapability(AgentConnectionPermission::CAPABILITY_FILES));
        self::assertSame(AgentConnectionScopeBoundary::KIND_CHANNEL, AgentConnectionReadBoundary::kindOfCapability(AgentConnectionPermission::CAPABILITY_CHAT));
        self::assertNull(AgentConnectionReadBoundary::kindOfCapability(AgentConnectionPermission::CAPABILITY_MESSAGING));
    }

    public function testTheOwnersPlaceNarrowsTheConnectionItselfKeepsOtherAndSystemLinesAndTheHistoryRevertsIt(): void
    {
        $this->personalConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, AgentConnectionScopeBoundary::FOLDER_RULE_MY_DRIVE),
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_CALENDAR, 'primary')
        );
        $profileBefore = $this->getProfilesService()->buildProfile($this->personalConnection, self::OWNER_ACCOUNT_ID, true);
        $mailBoundaryBefore = $this->findRow($profileBefore, AgentConnectionPermission::CAPABILITY_MAIL)->cells[0]->readBoundary;
        self::assertTrue($mailBoundaryBefore?->isAll, 'no label set: "all mails"');
        self::assertTrue($mailBoundaryBefore->mayChange);

        $this->getSettingsService()->setReadBoundary($this->personalConnection, null, AgentConnectionPermission::CAPABILITY_MAIL, ['INBOX', ' Label_7 ', 'INBOX', ''], self::OWNER_ACCOUNT_ID);
        self::assertSame(['INBOX', 'Label_7'], $this->personalConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_LABEL));
        self::assertSame(['primary'], $this->personalConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_CALENDAR), 'another kind stays');
        self::assertSame([AgentConnectionScopeBoundary::FOLDER_RULE_MY_DRIVE], $this->personalConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE), 'a system line stays');
        self::assertContains(self::PERSONAL_CONNECTION_ID . ':scopeBoundaries', $this->agentConnectionsService->persistedProperties);
        $mailBoundary = $this->findRow($this->getProfilesService()->buildProfile($this->personalConnection, self::OWNER_ACCOUNT_ID, true), AgentConnectionPermission::CAPABILITY_MAIL)->cells[0]->readBoundary;
        self::assertFalse($mailBoundary->isAll);
        self::assertSame(['INBOX', 'Label_7'], array_map(static fn($boundaryValue): string => $boundaryValue->value, $mailBoundary->values->getElements()));

        $boundaryEntries = $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_READ_BOUNDARY);
        self::assertCount(1, $boundaryEntries);
        self::assertSame(AgentConnectionPermissionSettingsService::READ_BOUNDARY_ALL, $boundaryEntries[0]->fromValue);
        self::assertSame('INBOX, Label_7', $boundaryEntries[0]->toValue);
        self::assertTrue($boundaryEntries[0]->isRevertible());

        $this->getSettingsService()->setReadBoundary($this->personalConnection, null, AgentConnectionPermission::CAPABILITY_MAIL, ['Label_7', 'INBOX'], self::OWNER_ACCOUNT_ID);
        self::assertCount(1, $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_READ_BOUNDARY), 'the same values in another order change nothing');

        $this->getSettingsService()->revert($boundaryEntries[0], $this->personalConnection, self::OWNER_ACCOUNT_ID);
        self::assertSame([], $this->personalConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_LABEL), 'reverted: all mails again');
        self::assertNotNull($boundaryEntries[0]->revertedAt);
        $revertEntry = $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_READ_BOUNDARY)[1];
        self::assertSame((int)$boundaryEntries[0]->id, $revertEntry->revertsChangeId);
        self::assertSame(AgentConnectionPermissionChange::TRIGGER_REVERT, $revertEntry->trigger);
    }

    public function testASpaceNarrowsItsReleaseOnlyAndTheOwnFoldersStayWithTheDriveRoots(): void
    {
        try {
            $this->getSettingsService()->setReadBoundary($this->personalConnection, self::TEAM_SPACE_ID, AgentConnectionPermission::CAPABILITY_CALENDAR, ['primary'], self::OWNER_ACCOUNT_ID);
            self::fail('no release to the space');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('not released', $refused->getMessage());
        }
        $agentConnectionRelease = $this->addRelease($this->personalConnection, [AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_READ]);
        $agentConnectionRelease->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_LABEL, 'INBOX'));
        $this->personalConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_CALENDAR, 'primary'));

        $this->getSettingsService()->setReadBoundary($this->personalConnection, self::TEAM_SPACE_ID, AgentConnectionPermission::CAPABILITY_CALENDAR, ['team-calendar@example.com'], self::OWNER_ACCOUNT_ID);
        self::assertSame(['team-calendar@example.com'], $agentConnectionRelease->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_CALENDAR));
        self::assertSame(['INBOX'], $agentConnectionRelease->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_LABEL), 'the release keeps its other kinds');
        self::assertSame(['primary'], $this->personalConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_CALENDAR), 'the connection itself is untouched');
        self::assertSame(self::TEAM_SPACE_ID, $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_READ_BOUNDARY)[0]->agentSpaceId);

        $spaceCell = $this->findRow($this->getProfilesService()->buildProfile($this->personalConnection, self::OWNER_ACCOUNT_ID, true), AgentConnectionPermission::CAPABILITY_CALENDAR)->cells[1];
        self::assertSame(['team-calendar@example.com'], array_map(static fn($boundaryValue): string => $boundaryValue->value, $spaceCell->readBoundary->values->getElements()));
        self::assertTrue($spaceCell->readBoundary->isNarrowedByConnection, 'the connection\'s own calendar boundary holds there too');

        try {
            $this->getSettingsService()->setReadBoundary($this->personalConnection, null, AgentConnectionPermission::CAPABILITY_FILES, ['folder-1'], self::OWNER_ACCOUNT_ID);
            self::fail('the own folders are the drive roots');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('drive roots', $refused->getMessage());
        }
        $this->expectException(AgentConnectionRefusedException::class);
        $this->getSettingsService()->setReadBoundary($this->personalConnection, null, AgentConnectionPermission::CAPABILITY_MESSAGING, ['x'], self::OWNER_ACCOUNT_ID);
    }

    public function testAFailedProviderListAnswersFreeEntryAndIsRecordedOnTheConnectionNeverAServerError(): void
    {
        $failingProfilesService = new class extends AgentConnectionPermissionProfilesService {
            protected function addProviderBoundaryChoices(AgentConnection $agentConnection, \DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter $connectionAdapter, string $kind, \DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionReadBoundaryChoices $boundaryChoices): void
            {
                $boundaryChoice = \DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionReadBoundaryValue::of('INBOX', 'INBOX');
                $boundaryChoices->choices->add($boundaryChoice);
                throw new \RuntimeException('labels: 503 from the provider');
            }
        };
        $mailChoices = $failingProfilesService->findReadBoundaryChoices($this->personalConnection, AgentConnectionPermission::CAPABILITY_MAIL);
        self::assertFalse($mailChoices->isListAvailable);
        self::assertTrue($mailChoices->allowsFreeEntry, 'free entry stays');
        self::assertSame([], $mailChoices->choices->getElements(), 'no half list');
        self::assertSame([self::PERSONAL_CONNECTION_ID . ':read boundary choices'], $this->agentConnectionsService->recordedProviderFailures);
    }

    public function testAFailedHistoryWriteNeverFailsTheChangeItDescribesAndGoesToTheIssuesLog(): void
    {
        $failingChangesService = new class extends AgentConnectionPermissionChangesService {
            /** @var string[] */
            public array $loggedFailures = [];

            public function hasTable(): bool
            {
                return true;
            }

            protected function insertEntry(\DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange $permissionChange): void
            {
                throw new \RuntimeException('history table: lock wait timeout');
            }

            protected function logFailedHistoryWrite(\Throwable $throwable, \DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange $permissionChange): void
            {
                $this->loggedFailures[] = $permissionChange->kind . ': ' . $throwable->getMessage();
            }
        };
        self::assertNull($failingChangesService->recordChange($this->personalConnection, AgentConnectionPermissionChange::KIND_APPROVER, null, null, 'OWNER', 'ASKER',
            AgentConnectionPermissionChange::TRIGGER_SETTINGS, self::OWNER_ACCOUNT_ID));
        self::assertSame(['APPROVER: history table: lock wait timeout'], $failingChangesService->loggedFailures);
    }

    public function testTheChoicesComeFromTheFakeProviderTheDriveRootsAndTheChannels(): void
    {
        FakeAgentConnectionAdapter::seed([
            'mailLabels' => [['labelId' => 'INBOX', 'name' => 'INBOX', 'labelType' => 'SYSTEM'], ['labelId' => 'Label_7', 'name' => 'Partner', 'labelType' => 'USER']],
            'calendars' => [['calendarId' => 'primary', 'name' => 'Alex', 'isPrimary' => true], ['calendarId' => 'team@group', 'name' => 'Team']],
            'contactGroups' => [['groupId' => 'contactGroups/abc', 'name' => 'Kunden']],
        ]);
        $profilesService = $this->getProfilesService();
        $mailChoices = $profilesService->findReadBoundaryChoices($this->personalConnection, AgentConnectionPermission::CAPABILITY_MAIL);
        self::assertSame(AgentConnectionScopeBoundary::KIND_LABEL, $mailChoices->kind);
        self::assertTrue($mailChoices->isListAvailable);
        self::assertSame(['INBOX' => 'INBOX', 'Label_7' => 'Partner'], $this->choicesByValue($mailChoices->choices->getElements()));
        self::assertSame(['primary' => 'Alex', 'team@group' => 'Team'], $this->choicesByValue($profilesService->findReadBoundaryChoices($this->personalConnection, AgentConnectionPermission::CAPABILITY_CALENDAR)->choices->getElements()));
        self::assertSame(['contactGroups/abc' => 'Kunden'], $this->choicesByValue($profilesService->findReadBoundaryChoices($this->personalConnection, AgentConnectionPermission::CAPABILITY_CONTACTS)->choices->getElements()));

        FakeAgentConnectionAdapter::seed(['mails' => [['messageId' => 'm1', 'labels' => ['INBOX', 'Label_9']]]]);
        self::assertArrayHasKey('Label_9', $this->choicesByValue($profilesService->findReadBoundaryChoices($this->personalConnection, AgentConnectionPermission::CAPABILITY_MAIL)->choices->getElements()), 'without labels of its own the fixture lists the labels of its mails');

        $driveReleasesService = new InMemoryAgentConnectionDriveReleasesService();
        $driveRoot = AgentConnectionDriveRoot::newInstance();
        $driveRoot->id = 1;
        $driveRoot->agentConnectionId = self::PERSONAL_CONNECTION_ID;
        $driveRoot->itemId = 'folder-1';
        $driveRoot->itemName = 'Verträge';
        $driveRoot->rootKind = AgentConnectionDriveRoot::KIND_FOLDER;
        $driveReleasesService->storedRoots[] = $driveRoot;
        $this->replaceService(AgentConnectionDriveReleasesService::class, $driveReleasesService);
        $filesChoices = $profilesService->findReadBoundaryChoices($this->personalConnection, AgentConnectionPermission::CAPABILITY_FILES);
        self::assertSame(['folder-1' => 'Verträge'], $this->choicesByValue($filesChoices->choices->getElements()));
        self::assertFalse($filesChoices->allowsFreeEntry, 'a folder of a space is one of the drive roots');
    }

    public function testTheChoiceTableNamesTheMainConnectionTheOthersAndThePersonalOneOnlyOnItsOwnersRequest(): void
    {
        $this->addRelease($this->agentConnection, [AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionRelease::CEILING_AS_CONNECTION, AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_READ]);
        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->agentConnection, self::TEAM_SPACE_ID, AgentConnectionPermission::CAPABILITY_MAIL, true, self::OWNER_ACCOUNT_ID);
        $profilesService = $this->getProfilesService();
        $agentSpaces = $profilesService->findChoiceAgentSpaces($this->buildConnectionSet($this->personalConnection, $this->agentConnection));
        self::assertSame([self::TEAM_SPACE_ID], array_map(static fn($agentSpace): int => $agentSpace->referenceId, $agentSpaces));

        $choiceTable = $profilesService->buildConnectionChoice(self::TEAM_SPACE_ID, $this->buildConnectionSet($this->personalConnection, $this->agentConnection), self::OWNER_ACCOUNT_ID, [self::PERSONAL_CONNECTION_ID => true]);
        self::assertSame('Space ' . self::TEAM_SPACE_ID, $choiceTable->agentSpaceLabel);
        self::assertSame([AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_CALENDAR], array_map(static fn($choiceRow): string => $choiceRow->capability, $choiceTable->rows->getElements()));
        $mailRow = $choiceTable->rows[0];
        self::assertSame(self::AGENT_CONNECTION_ID, $mailRow->mainConnection?->agentConnectionId);
        self::assertSame([], $mailRow->allowedConnections->getElements());
        self::assertSame([self::PERSONAL_CONNECTION_ID], array_map(static fn($choiceEntry): int => $choiceEntry->agentConnectionId, $mailRow->notAllowedConnections->getElements()));
        self::assertTrue($mailRow->notAllowedConnections[0]->isOwnerRequestOnly, 'a personal account with the switch on: only on its owner\'s request');
        self::assertTrue($mailRow->notAllowedConnections[0]->mayChange);
        $calendarRow = $choiceTable->rows[1];
        self::assertNull($calendarRow->mainConnection, 'no main connection for the calendar');
        self::assertSame([self::AGENT_CONNECTION_ID], array_map(static fn($choiceEntry): int => $choiceEntry->agentConnectionId, $calendarRow->allowedConnections->getElements()));
        self::assertFalse($calendarRow->notAllowedConnections[0]->isOwnerRequestOnly, 'reading never goes on request');

        $this->personalConnection->ownerRequestAllowed = false;
        $choiceTable = $profilesService->buildConnectionChoice(self::TEAM_SPACE_ID, $this->buildConnectionSet($this->personalConnection), self::OWNER_ACCOUNT_ID);
        self::assertFalse($choiceTable->rows[0]->notAllowedConnections[0]->isOwnerRequestOnly, 'switch off');
    }

    public function testTheHistoryFiltersReachTheQueryAndTheExportNamesEveryEntryWithoutFormulas(): void
    {
        $recordingChangesService = new class extends InMemoryPermissionChangesService {
            /** @var array<string, mixed> */
            public array $lastFilters = [];

            public function findChanges(array $agentConnectionIds, bool $includeApplicationCeilings, array $kinds = [], ?string $capability = null, ?int $agentSpaceId = null, ?int $changedByAccountId = null, bool $includeRefused = true, ?DateTime $since = null, int $limit = 100, int $offset = 0, ?DateTime $until = null): AgentConnectionPermissionChanges
            {
                $this->lastFilters = compact('agentConnectionIds', 'kinds', 'changedByAccountId', 'since', 'until', 'limit', 'offset');
                return AgentConnectionPermissionChanges::newInstance();
            }
        };
        $endpoints = new class {
            use AdminAgentConnectionPermissionsTrait;

            public AgentConnectionPermissionChangesService $recordingChangesService;

            protected function getPermissionChangesServiceOfEndpoints(): AgentConnectionPermissionChangesService
            {
                return $this->recordingChangesService;
            }

            public function readPage(AdminAgentConnectionPermissionChangesGetRequestDto $requestDto): void
            {
                $connectionOfHistory = \DDD\Domain\AI\Entities\Connections\AgentConnection::newInstance();
                $connectionOfHistory->id = 61;
                $connectionsOfHistory = \DDD\Domain\AI\Entities\Connections\AgentConnections::newInstance();
                $connectionsOfHistory->add($connectionOfHistory);
                $this->findPermissionChangesOfRequest($requestDto, $connectionsOfHistory, 50, 0);
            }
        };
        $endpoints->recordingChangesService = $recordingChangesService;
        $requestDto = new AdminAgentConnectionPermissionChangesGetRequestDto();
        $requestDto->kinds = 'LEVEL,READ_BOUNDARY,NONSENSE';
        $requestDto->accountId = self::OWNER_ACCOUNT_ID;
        $requestDto->since = '2030-12-01';
        $requestDto->until = '2030-12-09';
        $endpoints->readPage($requestDto);
        self::assertSame([AgentConnectionPermissionChange::KIND_LEVEL, AgentConnectionPermissionChange::KIND_READ_BOUNDARY], $recordingChangesService->lastFilters['kinds']);
        self::assertSame(self::OWNER_ACCOUNT_ID, $recordingChangesService->lastFilters['changedByAccountId']);
        self::assertSame('2030-12-01 00:00:00', $recordingChangesService->lastFilters['since']->format('Y-m-d H:i:s'));
        self::assertSame('2030-12-10 00:00:00', $recordingChangesService->lastFilters['until']->format('Y-m-d H:i:s'), 'the day of "until" is included');

        $requestDto->since = '2030-12-01T10:00:00+01:00';
        $endpoints->readPage($requestDto);
        self::assertSame('2030-12-01T10:00:00+01:00', $recordingChangesService->lastFilters['since']->format(DATE_ATOM));
        $requestDto->until = 'yesterday';
        $this->expectException(BadRequestException::class);
        $endpoints->readPage($requestDto);
    }

    public function testTheExportRowsNameConnectionsPeopleAndPlacesAndNeutraliseFormulas(): void
    {
        $permissionChanges = AgentConnectionPermissionChanges::newInstance();
        $levelChange = $this->permissionChangesService->recordChange($this->personalConnection, AgentConnectionPermissionChange::KIND_LEVEL, AgentConnectionPermission::CAPABILITY_MAIL, null,
            AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, AgentConnectionPermissionChange::TRIGGER_SETTINGS, self::OWNER_ACCOUNT_ID, '=HYPERLINK("x")');
        $permissionChanges->add($levelChange);
        $releaseChange = $this->permissionChangesService->recordChange($this->personalConnection, AgentConnectionPermissionChange::KIND_RELEASE, AgentConnectionPermission::CAPABILITY_MAIL, self::TEAM_SPACE_ID,
            AgentConnectionPermission::LEVEL_OFF, AgentConnectionPermission::LEVEL_READ, AgentConnectionPermissionChange::TRIGGER_SETTINGS, 99);
        $permissionChanges->add($releaseChange);
        $rows = $this->permissionChangesService->buildExportRows($permissionChanges, ['c' . self::PERSONAL_CONNECTION_ID => 'Alex · Mail', 'a' . self::OWNER_ACCOUNT_ID => 'Alex', 's' . self::TEAM_SPACE_ID => 'Sales']);
        self::assertSame(AgentConnectionPermissionChangesService::EXPORT_COLUMNS, $rows[0]);
        self::assertCount(3, $rows);
        $columnIndex = array_flip(AgentConnectionPermissionChangesService::EXPORT_COLUMNS);
        self::assertSame('Alex · Mail', $rows[1][$columnIndex['connection']]);
        self::assertSame('Alex', $rows[1][$columnIndex['changedBy']]);
        self::assertSame('Sales', $rows[2][$columnIndex['place']]);
        self::assertSame('#99', $rows[2][$columnIndex['changedBy']], 'an unknown person by id');

        $csvText = AgentConnectionPermissionChangesService::buildCsv($rows);
        self::assertStringStartsWith("\u{FEFF}\"id\",\"created\",\"kind\"", $csvText);
        self::assertStringContainsString('"\'=HYPERLINK(""x"")"', $csvText, 'a formula is written as text, quotes doubled');
        self::assertStringEndsWith("\r\n", $csvText);
    }

    /** @param array<int, \DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionReadBoundaryValue> $choices */
    protected function choicesByValue(array $choices): array
    {
        $labelsByValue = [];
        foreach ($choices as $choice) {
            $labelsByValue[$choice->value] = $choice->label;
        }
        return $labelsByValue;
    }

    protected function buildConnection(int $agentConnectionId, string $ownership, string $purpose): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $agentConnectionId;
        $agentConnection->displayName = 'Connection ' . $agentConnectionId;
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->ownership = $ownership;
        $agentConnection->accountId = $ownership === AgentConnection::OWNERSHIP_ACCOUNT_GRANTED ? self::OWNER_ACCOUNT_ID : null;
        $agentConnection->agentSpaceId = $ownership === AgentConnection::OWNERSHIP_AGENT_OWNED ? self::TEAM_SPACE_ID : null;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $agentConnection->purpose = $purpose;
        $this->agentConnectionsService->connectionsById[$agentConnectionId] = $agentConnection;
        return $agentConnection;
    }

    /** @param array<string, string> $levelsByCapability */
    protected function addRelease(AgentConnection $agentConnection, array $levelsByCapability): AgentConnectionRelease
    {
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->id = 700 + $this->agentConnectionsService->releases->count();
        $agentConnectionRelease->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_AGENT_SPACE;
        $agentConnectionRelease->agentSpaceId = self::TEAM_SPACE_ID;
        $agentConnectionRelease->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability($levelsByCapability);
        $this->agentConnectionsService->releases->add($agentConnectionRelease);
        return $agentConnectionRelease;
    }

    protected function findRow(AgentConnectionPermissionProfile $profile, string $capability): AgentConnectionPermissionRow
    {
        foreach ($profile->rows->getElements() as $permissionRow) {
            if ($permissionRow->capability === $capability) {
                return $permissionRow;
            }
        }
        self::fail("no row $capability");
    }

    protected function getProfilesService(): AgentConnectionPermissionProfilesService
    {
        /** @var AgentConnectionPermissionProfilesService $profilesService */
        $profilesService = DDDService::instance()->getService(AgentConnectionPermissionProfilesService::class);
        return $profilesService;
    }

    protected function getSettingsService(): AgentConnectionPermissionSettingsService
    {
        /** @var AgentConnectionPermissionSettingsService $settingsService */
        $settingsService = DDDService::instance()->getService(AgentConnectionPermissionSettingsService::class);
        return $settingsService;
    }

    protected function buildConnectionSet(AgentConnection ...$agentConnections): \DDD\Domain\AI\Entities\Connections\AgentConnections
    {
        $connectionSet = \DDD\Domain\AI\Entities\Connections\AgentConnections::newInstance();
        $connectionSet->add(...$agentConnections);
        return $connectionSet;
    }
}
