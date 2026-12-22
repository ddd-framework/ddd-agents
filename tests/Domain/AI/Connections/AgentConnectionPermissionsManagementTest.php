<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequest;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionCell;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionChangeLine;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionLimit;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionWayOut;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPurposePreset;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionApprovalRequestsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionChangesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionProfilesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionSettingsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionsSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\Connections\FixturePermissionsSchemaService;
use DDD\Tests\Agents\Support\Connections\InMemoryPermissionChangesService;
use DDD\Tests\Agents\Support\Connections\PermissionsAgentConnectionsService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The permissions management of the connections (the permissions release): the presets per purpose, the
 * owner's explicit request (only the owner of a personal account, only the named connection, only a creating or
 * sending step), "Allein" never for a personal account in a space, who approves, the main connection of an account
 * "for the agent", the profile with its limits, the explainer, the purpose change that never raises silently, the cell
 * editor and the history of every change.
 */
class AgentConnectionPermissionsManagementTest extends IntegrationTestCase
{
    protected const int OWNER_ACCOUNT_ID = 7;
    protected const int MEMBER_ACCOUNT_ID = 8;
    protected const int TEAM_SPACE_ID = 2;
    protected const int PERSONAL_CONNECTION_ID = 51;
    protected const int AGENT_CONNECTION_ID = 52;

    protected PermissionsAgentConnectionsService $agentConnectionsService;

    protected InMemoryPermissionChangesService $permissionChangesService;

    protected FixturePermissionsSchemaService $permissionsSchemaService;

    protected AgentConnection $personalConnection;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        $this->agentConnectionsService = new PermissionsAgentConnectionsService();
        $this->permissionChangesService = new InMemoryPermissionChangesService();
        $this->permissionsSchemaService = new FixturePermissionsSchemaService();
        $this->permissionsSchemaService->isSchemaPresent = true;
        $this->replaceService(AgentConnectionsService::class, $this->agentConnectionsService);
        $this->replaceService(AgentConnectionPermissionChangesService::class, $this->permissionChangesService);
        $this->replaceService(AgentConnectionPermissionsSchemaService::class, $this->permissionsSchemaService);
        $this->replaceService(AgentConnectionPermissionSettingsService::class, new class extends AgentConnectionPermissionSettingsService {
            protected function findOpenApprovalRequestsOfConnection(AgentConnection $agentConnection): \DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequests
            {
                return \DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequests::newInstance();
            }

            protected function findScheduleMandatesOfConnection(AgentConnection $agentConnection): \DDD\Domain\AI\Entities\Mandates\AgentMandates
            {
                return \DDD\Domain\AI\Entities\Mandates\AgentMandates::newInstance();
            }
        });
        $this->personalConnection = $this->buildConnection(self::PERSONAL_CONNECTION_ID, AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, AgentConnection::PURPOSE_PERSONAL);
        $this->agentConnection = $this->buildConnection(self::AGENT_CONNECTION_ID, AgentConnection::OWNERSHIP_AGENT_OWNED, AgentConnection::PURPOSE_AGENT);
        $this->agentConnectionsService->shareableAgentSpaceIds = [self::TEAM_SPACE_ID];
        $this->agentConnectionsService->memberAgentSpaceIdsByAccountId = [self::OWNER_ACCOUNT_ID => [self::TEAM_SPACE_ID], self::MEMBER_ACCOUNT_ID => [self::TEAM_SPACE_ID]];
        foreach ([self::PERSONAL_CONNECTION_ID, self::AGENT_CONNECTION_ID] as $agentConnectionId) {
            $this->agentConnectionsService->addPermission($agentConnectionId, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_SEND_BY_RULE);
            $this->agentConnectionsService->addPermission($agentConnectionId, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::LEVEL_READ);
        }
    }

    public function testThePackagePresetsFollowTheOwnersDecisionsAndAConfiguredPresetReplacesOnePurposeWhole(): void
    {
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::fromArray([]);
        $agentPreset = $agentConnectionsConfiguration->getPurposePreset(AgentConnection::PURPOSE_AGENT);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $agentPreset->getLevelOf(AgentConnectionPermission::CAPABILITY_MAIL));
        self::assertSame(AgentConnection::APPROVER_ASKER, $agentPreset->approverRule);
        self::assertSame(AgentConnectionPurposePreset::MAIN_ALWAYS, $agentPreset->becomesMain);
        self::assertSame(AgentConnectionPurposePreset::PLACES_SHAREABLE_SPACES, $agentPreset->places);
        $personalPreset = $agentConnectionsConfiguration->getPurposePreset(AgentConnection::PURPOSE_PERSONAL);
        self::assertSame(AgentConnectionPurposePreset::PLACES_NONE, $personalPreset->places, 'a personal account gives no space anything');
        self::assertSame(AgentConnection::APPROVER_OWNER, $personalPreset->approverRule);
        self::assertSame(AgentConnectionPurposePreset::MAIN_NEVER, $personalPreset->becomesMain);
        self::assertTrue($personalPreset->ownerRequestAllowed, 'the switch is on by default for a personal account');
        self::assertFalse($agentConnectionsConfiguration->getPurposePreset(AgentConnection::PURPOSE_TEAM)->ownerRequestAllowed, 'the path exists for personal accounts only');

        $configuredPreset = AgentConnectionsConfiguration::fromArray(['purposePresets' => [AgentConnection::PURPOSE_TEAM => ['levels' => ['MAIL' => 'nonsense'], 'ownerRequestAllowed' => true]]])
            ->getPurposePreset(AgentConnection::PURPOSE_TEAM);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $configuredPreset->getLevelOf(AgentConnectionPermission::CAPABILITY_MAIL), 'an unknown level reads as READ (fail closed)');
        self::assertSame(AgentConnectionPurposePreset::PLACES_NONE, $configuredPreset->places, 'the configured purpose replaces the default whole');
        self::assertFalse($configuredPreset->ownerRequestAllowed, 'never for a team account, even when configured');
    }

    public function testTheOwnersRequestHoldsOnlyForTheOwnerOfAPersonalAccountTheNamedConnectionAndTheSwitch(): void
    {
        $sharedConversationId = 900;
        $this->agentConnectionsService->conversationIdsReadByOthers = [$sharedConversationId];
        $reachOfSharedConversation = AgentConnectionReach::inSpace(self::TEAM_SPACE_ID);
        $reachOfSharedConversation->aIConversationId = $sharedConversationId;
        self::assertNull($this->agentConnectionsService->getAccessOfAccount($this->personalConnection, self::OWNER_ACCOUNT_ID, $reachOfSharedConversation), 'not released, nobody asked: no access');

        $ownerRequestReach = $reachOfSharedConversation->withOwnerRequest(self::PERSONAL_CONNECTION_ID, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND);
        $ownerAccess = $this->agentConnectionsService->getAccessOfAccount($this->personalConnection, self::OWNER_ACCOUNT_ID, $ownerRequestReach, AgentConnectionPermission::CAPABILITY_MAIL);
        self::assertSame(AgentConnectionAccess::KIND_OWNER_REQUEST, $ownerAccess?->kind);
        self::assertTrue($ownerAccess->admitsOperation(AgentConnectionAction::OPERATION_SEND));
        self::assertFalse($ownerAccess->admitsOperation('READ'), 'never a read on request');
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $ownerAccess->getCeiling(AgentConnectionPermission::CAPABILITY_FILES), 'only the one capability');
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE,
            $this->agentConnectionsService->getEffectiveLevel($this->personalConnection, AgentConnectionPermission::CAPABILITY_MAIL, self::OWNER_ACCOUNT_ID, $ownerRequestReach),
            'the connection\'s own level applies, no release ceiling');

        self::assertNull($this->agentConnectionsService->getAccessOfAccount($this->personalConnection, self::MEMBER_ACCOUNT_ID, $ownerRequestReach, AgentConnectionPermission::CAPABILITY_MAIL), 'nobody else triggers it');
        self::assertNull($this->agentConnectionsService->getAccessOfAccount($this->personalConnection, self::OWNER_ACCOUNT_ID,
            $reachOfSharedConversation->withOwnerRequest(self::AGENT_CONNECTION_ID, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND), AgentConnectionPermission::CAPABILITY_MAIL),
            'only the connection the call named');

        $this->personalConnection->ownerRequestAllowed = false;
        self::assertNull($this->agentConnectionsService->getAccessOfAccount($this->personalConnection, self::OWNER_ACCOUNT_ID, $ownerRequestReach, AgentConnectionPermission::CAPABILITY_MAIL), 'switch off');
        $this->personalConnection->ownerRequestAllowed = null;
        $this->personalConnection->purpose = AgentConnection::PURPOSE_TEAM;
        self::assertNull($this->agentConnectionsService->getAccessOfAccount($this->personalConnection, self::OWNER_ACCOUNT_ID, $ownerRequestReach, AgentConnectionPermission::CAPABILITY_MAIL), 'a team account has no such path');
    }

    public function testAPersonalAccountNeverActsAloneInASpaceWhetherTheDdlRanOrThePurposeIsStored(): void
    {
        $this->addRelease($this->personalConnection, [AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionRelease::CEILING_AS_CONNECTION]);
        $memberReach = AgentConnectionReach::inSpace(self::TEAM_SPACE_ID);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL,
            $this->agentConnectionsService->getEffectiveLevel($this->personalConnection, AgentConnectionPermission::CAPABILITY_MAIL, self::MEMBER_ACCOUNT_ID, $memberReach));
        $this->addRelease($this->agentConnection, [AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionRelease::CEILING_AS_CONNECTION]);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE,
            $this->agentConnectionsService->getEffectiveLevel($this->agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, self::MEMBER_ACCOUNT_ID, $memberReach), 'an account for the agent acts alone');

        $this->personalConnection->purpose = null;
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL,
            $this->agentConnectionsService->getEffectiveLevel($this->personalConnection, AgentConnectionPermission::CAPABILITY_MAIL, self::MEMBER_ACCOUNT_ID, $memberReach), 'a row of before without a stored purpose is personal by its ownership');

        $this->permissionsSchemaService->isSchemaPresent = false;
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL,
            $this->agentConnectionsService->getEffectiveLevel($this->personalConnection, AgentConnectionPermission::CAPABILITY_MAIL, self::MEMBER_ACCOUNT_ID, $memberReach), 'before the DDL the cap holds as well');
        self::assertSame(AgentConnection::PURPOSE_PERSONAL, $this->agentConnectionsService->findPurposeOfConnection($this->personalConnection), 'before the DDL the ownership stands for the purpose');
    }

    public function testARowOfBeforeWorksWithoutTheDataStepAndOnlyANewConnectionWaitsForThePurposeChoice(): void
    {
        $this->personalConnection->purpose = null;
        $this->agentConnection->purpose = null;
        self::assertFalse($this->agentConnectionsService->isPurposeChoicePending($this->personalConnection), 'a row of before is never pending');
        self::assertSame(AgentConnection::PURPOSE_PERSONAL, $this->agentConnectionsService->findPurposeOfConnection($this->personalConnection));
        self::assertSame(AgentConnection::PURPOSE_AGENT, $this->agentConnectionsService->findPurposeOfConnection($this->agentConnection));
        self::assertSame(AgentConnection::APPROVER_OWNER, $this->agentConnectionsService->findApproverRuleOfConnection($this->personalConnection));
        self::assertSame(AgentConnection::APPROVER_ASKER, $this->agentConnectionsService->findApproverRuleOfConnection($this->agentConnection));

        $this->personalConnection->purpose = AgentConnection::PURPOSE_PENDING;
        self::assertTrue($this->agentConnectionsService->isPurposeChoicePending($this->personalConnection), 'the marker of a new connection');
        self::assertNull($this->agentConnectionsService->findPurposeOfConnection($this->personalConnection));

        $newPersonalConnection = $this->agentConnectionsService->createPendingConnection(AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, AgentConnection::PROVIDER_FAKE, self::OWNER_ACCOUNT_ID, self::OWNER_ACCOUNT_ID, 'New');
        self::assertSame(AgentConnection::PURPOSE_PENDING, $newPersonalConnection->purpose, 'a new personal sign-in carries the marker');
        $newAgentConnection = $this->agentConnectionsService->createPendingConnection(AgentConnection::OWNERSHIP_AGENT_OWNED, AgentConnection::PROVIDER_FAKE, null, self::OWNER_ACCOUNT_ID, 'Bot');
        self::assertSame(AgentConnection::PURPOSE_AGENT, $newAgentConnection->purpose, 'a system connection is prefilled');

        $this->permissionsSchemaService->isSchemaPresent = false;
        self::assertFalse($this->agentConnectionsService->isPurposeChoicePending($this->personalConnection), 'before the DDL nothing is pending');
    }

    public function testThePersonalAccountsOwnerApprovesWhatAnotherPersonAskedForAndNobodyElse(): void
    {
        $approvalRequest = AgentConnectionApprovalRequest::newInstance();
        $approvalRequest->accountId = self::MEMBER_ACCOUNT_ID;
        $approvalRequest->capability = AgentConnectionPermission::CAPABILITY_MAIL;
        /** @var AgentConnectionApprovalRequestsService $approvalRequestsService */
        $approvalRequestsService = DDDService::instance()->getService(AgentConnectionApprovalRequestsService::class);
        self::assertTrue($approvalRequestsService->isOnlyTheConnectionOwnerApproving($approvalRequest, $this->personalConnection));
        self::assertFalse($approvalRequestsService->mayApprove($approvalRequest, $this->personalConnection, self::MEMBER_ACCOUNT_ID), 'the person who asked does not approve');
        self::assertTrue($approvalRequestsService->mayApprove($approvalRequest, $this->personalConnection, self::OWNER_ACCOUNT_ID));

        $this->personalConnection->approverRule = AgentConnection::APPROVER_ASKER;
        self::assertFalse($approvalRequestsService->isOnlyTheConnectionOwnerApproving($approvalRequest, $this->personalConnection), 'the owner may let the asker approve');
        self::assertFalse($approvalRequestsService->isOnlyTheConnectionOwnerApproving($approvalRequest, $this->agentConnection), 'an account for the agent: the asker');
    }

    public function testAnAccountForTheAgentBecomesTheMainConnectionOfTheSpaceItIsReleasedToAndAPersonalOneNever(): void
    {
        $this->agentConnectionsService->releaseToAgentSpace($this->personalConnection, self::TEAM_SPACE_ID,
            AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_READ]), self::OWNER_ACCOUNT_ID);
        self::assertFalse($this->findWholeRelease($this->personalConnection)->isMainForCapability(AgentConnectionPermission::CAPABILITY_MAIL), 'never silently a personal account');

        $this->agentConnectionsService->releaseToAgentSpace($this->agentConnection, self::TEAM_SPACE_ID,
            AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionRelease::CEILING_AS_CONNECTION]), self::OWNER_ACCOUNT_ID);
        self::assertTrue($this->findWholeRelease($this->agentConnection)->isMainForCapability(AgentConnectionPermission::CAPABILITY_MAIL));
        $releaseEntries = $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_RELEASE);
        self::assertSame(AgentConnectionPermissionChangesService::VALUE_FOLLOWS_CONNECTION, end($releaseEntries)->toValue, 'the history names "follows the connection"');
        self::assertNotSame([], $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_MAIN_CONNECTION));
    }

    public function testTheProfileNamesTheLimitOfEveryCellAndTheOwnersPathWhereTheSpaceGivesLess(): void
    {
        $this->addRelease($this->personalConnection, [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionRelease::CEILING_AS_CONNECTION]);
        $profile = $this->getProfilesService()->buildProfile($this->personalConnection, self::OWNER_ACCOUNT_ID, true);
        self::assertSame(AgentConnection::PURPOSE_PERSONAL, $profile->purpose);
        self::assertSame(['owner', 'space-' . self::TEAM_SPACE_ID], array_map(static fn($place): string => $place->placeKey, $profile->places->getElements()));
        $mailRow = $this->findRow($profile, AgentConnectionPermission::CAPABILITY_MAIL);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $mailRow->cells[0]->effectiveLevel, 'only me: the connection\'s level');
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, $mailRow->cells[1]->effectiveLevel);
        self::assertSame(AgentConnectionPermissionCell::LIMIT_PERSONAL_IN_SPACE, $mailRow->cells[1]->limitKind);
        self::assertTrue($mailRow->cells[1]->isFollowing);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, $mailRow->cells[1]->highestSelectableLevel, '"Allein" is never offered there');
        self::assertSame([], $mailRow->cells[1]->ownerRequestOperations, 'the release already lets the owner confirm there');
        $filesRow = $this->findRow($profile, AgentConnectionPermission::CAPABILITY_FILES);
        self::assertSame(AgentConnectionPermissionCell::LIMIT_SAME, $filesRow->cells[1]->limitKind, 'the release equals the connection\'s READ');

        foreach ($this->agentConnectionsService->permissions->getElements() as $agentConnectionPermission) {
            if ((int)$agentConnectionPermission->agentConnectionId === self::PERSONAL_CONNECTION_ID && $agentConnectionPermission->capability === AgentConnectionPermission::CAPABILITY_FILES) {
                $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL;
            }
        }
        $filesRow = $this->findRow($this->getProfilesService()->buildProfile($this->personalConnection, self::OWNER_ACCOUNT_ID, true), AgentConnectionPermission::CAPABILITY_FILES);
        self::assertSame(AgentConnectionPermissionCell::LIMIT_RELEASE, $filesRow->cells[1]->limitKind);
        self::assertSame([AgentConnectionAction::OPERATION_DRAFT, AgentConnectionAction::OPERATION_CREATE], $filesRow->cells[1]->ownerRequestOperations, 'where the space gives less: the owner\'s path, up to the connection\'s level');

        $agentProfile = $this->getProfilesService()->buildProfile($this->agentConnection, self::OWNER_ACCOUNT_ID, true);
        self::assertNull($this->findRow($agentProfile, AgentConnectionPermission::CAPABILITY_MAIL)->cells[0]->effectiveLevel, 'a system connection has no "only me"');
        self::assertSame(AgentConnectionPermissionCell::LIMIT_NOT_RELEASED, $this->findRow($agentProfile, AgentConnectionPermission::CAPABILITY_MAIL)->cells[1]->limitKind);
    }

    public function testTheExplainerNamesTheStoppingLimitAndTheWaysOutOfTheOwnerAndOfAnotherPerson(): void
    {
        $this->addRelease($this->personalConnection, [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $this->addRelease($this->agentConnection, [AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionRelease::CEILING_AS_CONNECTION]);
        $placeKey = AgentConnectionPermissionProfilesService::buildPlaceKeyOfSpace(self::TEAM_SPACE_ID);

        $ownerExplanation = $this->getProfilesService()->explain($this->personalConnection, AgentConnectionPermission::CAPABILITY_MAIL, $placeKey, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, true);
        self::assertSame(AgentConnectionPermissionLimit::KIND_RELEASE, $ownerExplanation->stoppingLimitKind);
        self::assertSame([AgentConnectionPermissionLimit::KIND_CONNECTION_LEVEL, AgentConnectionPermissionLimit::KIND_RELEASE, AgentConnectionPermissionLimit::KIND_APPLICATION_CEILING],
            array_map(static fn($permissionLimit): string => $permissionLimit->kind, $ownerExplanation->limits->getElements()));
        $ownerWays = array_map(static fn($wayOut): string => $wayOut->kind, $ownerExplanation->waysOut->getElements());
        self::assertSame(AgentConnectionPermissionWayOut::KIND_USE_AGENT_CONNECTION, $ownerWays[0], 'an account for the agent first');
        self::assertContains(AgentConnectionPermissionWayOut::KIND_RELEASE, $ownerWays);
        self::assertContains(AgentConnectionPermissionWayOut::KIND_OWNER_REQUEST, $ownerWays);

        $memberExplanation = $this->getProfilesService()->explain($this->personalConnection, AgentConnectionPermission::CAPABILITY_MAIL, $placeKey, self::MEMBER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, false);
        $memberWays = array_map(static fn($wayOut): string => $wayOut->kind, $memberExplanation->waysOut->getElements());
        self::assertNotContains(AgentConnectionPermissionWayOut::KIND_OWNER_REQUEST, $memberWays, 'the owner\'s path is offered to the owner only');
        self::assertContains(AgentConnectionPermissionWayOut::KIND_ASK_OWNER, $memberWays);
    }

    public function testAPurposeChangeLowersAtOnceAndRaisesOnlyTheTickedLines(): void
    {
        $this->personalConnection->purpose = AgentConnection::PURPOSE_AGENT;
        $this->addRelease($this->personalConnection, [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $settingsService = $this->getSettingsService();
        $preview = $settingsService->previewPurposeChange($this->personalConnection, AgentConnection::PURPOSE_PERSONAL, self::OWNER_ACCOUNT_ID);
        $linesByKey = [];
        foreach ($preview->lines->getElements() as $changeLine) {
            $linesByKey[$changeLine->lineKey] = $changeLine;
        }
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, $linesByKey['LEVEL:MAIL:']->toValue);
        self::assertFalse($linesByKey['LEVEL:MAIL:']->isRaise);
        self::assertSame(AgentConnectionPermissionChangesService::VALUE_NOT_RELEASED, $linesByKey['PLACE::' . self::TEAM_SPACE_ID]->toValue, 'a personal account gives the space nothing');
        self::assertTrue($preview->canKeepReleases);

        $settingsService->setPurpose($this->personalConnection, AgentConnection::PURPOSE_PERSONAL, self::OWNER_ACCOUNT_ID, [], false);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, $this->findLevel(self::PERSONAL_CONNECTION_ID, AgentConnectionPermission::CAPABILITY_MAIL));
        self::assertNull($this->findWholeReleaseOrNull($this->personalConnection), 'the release ended');
        self::assertSame(AgentConnection::PURPOSE_PERSONAL, $this->personalConnection->purpose);
        self::assertNotNull($this->personalConnection->purposeConfirmedAt);
        self::assertNotSame([], $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_PURPOSE));

        $raisePreview = $settingsService->previewPurposeChange($this->personalConnection, AgentConnection::PURPOSE_AGENT, self::OWNER_ACCOUNT_ID);
        $raiseKeys = array_map(static fn(AgentConnectionPermissionChangeLine $changeLine): string => $changeLine->lineKey, array_filter($raisePreview->lines->getElements(), static fn(AgentConnectionPermissionChangeLine $changeLine): bool => $changeLine->isRaise));
        self::assertContains('LEVEL:MAIL:', $raiseKeys);
        self::assertContains('PLACE::' . self::TEAM_SPACE_ID, $raiseKeys);
        $settingsService->setPurpose($this->personalConnection, AgentConnection::PURPOSE_AGENT, self::OWNER_ACCOUNT_ID, ['PLACE::' . self::TEAM_SPACE_ID], false);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, $this->findLevel(self::PERSONAL_CONNECTION_ID, AgentConnectionPermission::CAPABILITY_MAIL), 'an unticked raise stays');
        self::assertNotNull($this->findWholeReleaseOrNull($this->personalConnection), 'the ticked place was released');
    }

    public function testThePersonalPurposeEndsTheReleaseToEverySpaceOfTheAccountAndNamesItsSpaces(): void
    {
        $this->personalConnection->purpose = AgentConnection::PURPOSE_AGENT;
        $accountSpacesRelease = $this->agentConnectionsService->releaseToAccountSpaces($this->personalConnection,
            AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]), self::OWNER_ACCOUNT_ID);
        $settingsService = $this->getSettingsService();
        $preview = $settingsService->previewPurposeChange($this->personalConnection, AgentConnection::PURPOSE_PERSONAL, self::OWNER_ACCOUNT_ID);
        $lineKeys = array_map(static fn(AgentConnectionPermissionChangeLine $changeLine): string => $changeLine->lineKey, $preview->lines->getElements());
        self::assertContains('PLACE::' . self::TEAM_SPACE_ID, $lineKeys, 'a space covered by the release to every space is a place that ends');

        $settingsService->setPurpose($this->personalConnection, AgentConnection::PURPOSE_PERSONAL, self::OWNER_ACCOUNT_ID, [], false);
        self::assertFalse($accountSpacesRelease->isActive(), 'the release to every space ended with its places');
        self::assertNull($this->agentConnectionsService->findActiveAccountSpacesReleaseOfConnection($this->personalConnection));
        self::assertSame([], $this->agentConnectionsService->findWholeShareAgentSpaceIds($this->personalConnection));
    }

    public function testLeavingThePersonalPurposeNamesTheSpacesWhereTheCapOfAPersonalAccountEnds(): void
    {
        $this->addRelease($this->personalConnection, [AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_SEND_BY_RULE]);
        $settingsService = $this->getSettingsService();
        $isLiftedLine = static fn(AgentConnectionPermissionChangeLine $changeLine): bool => $changeLine->field === AgentConnectionPermissionChangeLine::FIELD_PERSONAL_CAP_LIFTED;
        $agentPreview = $settingsService->previewPurposeChange($this->personalConnection, AgentConnection::PURPOSE_AGENT, self::OWNER_ACCOUNT_ID);
        $liftedLines = array_values(array_filter($agentPreview->lines->getElements(), $isLiftedLine));
        self::assertCount(1, $liftedLines, 'the space where the cap ends is named');
        self::assertSame(AgentConnectionPermission::CAPABILITY_MAIL, $liftedLines[0]->capability);
        self::assertSame(self::TEAM_SPACE_ID, $liftedLines[0]->agentSpaceId);
        self::assertSame(AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE, $liftedLines[0]->fromValue);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $liftedLines[0]->toValue, 'the stored ceiling of the release applies again');
        self::assertFalse($liftedLines[0]->isRaise, 'not a choice: it comes with the purpose');
        self::assertFalse($liftedLines[0]->isOptional);

        // the team preset lowers the mail to "… with approval" at once: nothing rises above the cap there
        $teamPreview = $settingsService->previewPurposeChange($this->personalConnection, AgentConnection::PURPOSE_TEAM, self::OWNER_ACCOUNT_ID);
        self::assertSame([], array_values(array_filter($teamPreview->lines->getElements(), $isLiftedLine)));
        $samePurposePreview = $settingsService->previewPurposeChange($this->personalConnection, AgentConnection::PURPOSE_PERSONAL, self::OWNER_ACCOUNT_ID);
        self::assertSame([], array_values(array_filter($samePurposePreview->lines->getElements(), $isLiftedLine)));
    }

    public function testRevertingAPurposeGoesThroughThePurposeFlowWithLoweringsOnlyAndNeverToNotChosen(): void
    {
        $settingsService = $this->getSettingsService();
        $settingsService->setPurpose($this->personalConnection, AgentConnection::PURPOSE_AGENT, self::OWNER_ACCOUNT_ID, ['PLACE::' . self::TEAM_SPACE_ID], false);
        self::assertNotNull($this->findWholeReleaseOrNull($this->personalConnection), 'the ticked place was released');
        $purposeEntry = $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_PURPOSE)[0];
        self::assertSame([AgentConnection::PURPOSE_PERSONAL, AgentConnection::PURPOSE_AGENT], [$purposeEntry->fromValue, $purposeEntry->toValue]);

        $settingsService->revert($purposeEntry, $this->personalConnection, self::OWNER_ACCOUNT_ID);
        self::assertSame(AgentConnection::PURPOSE_PERSONAL, $this->personalConnection->purpose);
        self::assertNull($this->findWholeReleaseOrNull($this->personalConnection), 'the preset of the purpose lowers: the release ends');
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, $this->findLevel(self::PERSONAL_CONNECTION_ID, AgentConnectionPermission::CAPABILITY_MAIL), 'lowered to the preset');
        $revertEntry = $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_PURPOSE)[1];
        self::assertSame(AgentConnectionPermissionChange::TRIGGER_REVERT, $revertEntry->trigger);
        self::assertSame((int)$purposeEntry->id, $revertEntry->revertsChangeId);
        self::assertNotNull($purposeEntry->revertedAt);

        $backfillEntry = AgentConnectionPermissionChange::newInstance();
        $backfillEntry->id = 99;
        $backfillEntry->agentConnectionId = self::PERSONAL_CONNECTION_ID;
        $backfillEntry->kind = AgentConnectionPermissionChange::KIND_PURPOSE;
        $backfillEntry->fromValue = null;
        $backfillEntry->toValue = AgentConnection::PURPOSE_PERSONAL;
        try {
            $settingsService->revert($backfillEntry, $this->personalConnection, self::OWNER_ACCOUNT_ID);
            self::fail('a purpose never goes back to "not chosen"');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('not chosen', $refused->getMessage());
        }
        self::assertSame(AgentConnection::PURPOSE_PERSONAL, $this->personalConnection->purpose);
    }

    public function testTheCellEditorRefusesAloneForAPersonalAccountAndTheHistoryRevertsAChange(): void
    {
        $settingsService = $this->getSettingsService();
        try {
            $settingsService->setPlaceLevel($this->personalConnection, self::TEAM_SPACE_ID, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_SEND_BY_RULE, self::OWNER_ACCOUNT_ID);
            self::fail('"Allein" for a personal account in a space');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('at most with approval', $refused->getMessage());
        }
        $settingsService->setPlaceLevel($this->personalConnection, self::TEAM_SPACE_ID, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_READ, self::OWNER_ACCOUNT_ID);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->findWholeRelease($this->personalConnection)->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_MAIL));
        $releaseEntry = $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_RELEASE)[0];
        self::assertSame(AgentConnectionPermissionChangesService::VALUE_NOT_RELEASED, $releaseEntry->fromValue);

        $settingsService->revert($releaseEntry, $this->personalConnection, self::OWNER_ACCOUNT_ID);
        self::assertNull($this->findWholeReleaseOrNull($this->personalConnection), 'reverted: not released again');
        self::assertNotNull($releaseEntry->revertedAt);

        $settingsService->setApproverRule($this->personalConnection, AgentConnection::APPROVER_ASKER, self::OWNER_ACCOUNT_ID);
        $settingsService->setOwnerRequestAllowed($this->personalConnection, false, self::OWNER_ACCOUNT_ID);
        self::assertSame(['OWNER', 'ASKER'], [$this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_APPROVER)[0]->fromValue, $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_APPROVER)[0]->toValue]);
        self::assertSame('OFF', $this->permissionChangesService->findRecordedOfKind(AgentConnectionPermissionChange::KIND_OWNER_REQUEST_SWITCH)[0]->toValue);
        try {
            $settingsService->setOwnerRequestAllowed($this->agentConnection, true, self::OWNER_ACCOUNT_ID);
            self::fail('a system connection has no owner\'s path');
        } catch (AgentConnectionRefusedException) {
            self::assertTrue(true);
        }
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
    protected function addRelease(AgentConnection $agentConnection, array $levelsByCapability): void
    {
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->id = 500 + $this->agentConnectionsService->releases->count();
        $agentConnectionRelease->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_AGENT_SPACE;
        $agentConnectionRelease->agentSpaceId = self::TEAM_SPACE_ID;
        $agentConnectionRelease->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability($levelsByCapability);
        $this->agentConnectionsService->releases->add($agentConnectionRelease);
    }

    protected function findWholeRelease(AgentConnection $agentConnection): AgentConnectionRelease
    {
        $agentConnectionRelease = $this->findWholeReleaseOrNull($agentConnection);
        self::assertNotNull($agentConnectionRelease);
        return $agentConnectionRelease;
    }

    protected function findWholeReleaseOrNull(AgentConnection $agentConnection): ?AgentConnectionRelease
    {
        return $this->getProfilesService()->findWholeReleaseToSpace($agentConnection, self::TEAM_SPACE_ID);
    }

    protected function findRow(\DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionProfile $profile, string $capability): \DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionRow
    {
        foreach ($profile->rows->getElements() as $permissionRow) {
            if ($permissionRow->capability === $capability) {
                return $permissionRow;
            }
        }
        self::fail("no row $capability");
    }

    protected function findLevel(int $agentConnectionId, string $capability): string
    {
        foreach ($this->agentConnectionsService->permissions->getElements() as $agentConnectionPermission) {
            if ((int)$agentConnectionPermission->agentConnectionId === $agentConnectionId && $agentConnectionPermission->capability === $capability) {
                return (string)$agentConnectionPermission->level;
            }
        }
        return AgentConnectionPermission::LEVEL_OFF;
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
}
