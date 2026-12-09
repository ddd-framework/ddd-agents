<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissions;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\DriveRootSpacesAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDriveReleasesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A root released to a space works there without sharing the whole connection: the space gets FILES alone, on its
 * released roots only, at the chosen level (none: as the connection; never above the connection's own); the release
 * follows the roots, a share of the whole connection replaces it, and sharing names the capabilities that go along.
 */
class AgentConnectionDriveRootsOnlyReleaseTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 4;
    protected const int MEMBER_OF_A_ACCOUNT_ID = 5;
    protected const int SPACE_A = 13;
    protected const int SPACE_B = 14;

    protected InMemoryAgentConnectionDriveReleasesService $driveReleasesService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'root-a', 'name' => 'Team A', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'root-b', 'name' => 'Team B', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
        ]]]);
        $this->driveReleasesService = new InMemoryAgentConnectionDriveReleasesService();
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 41;
        $this->agentConnection->displayName = 'Team drive';
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $this->agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $agentConnectionsService = $this->driveReleasesService->inMemoryConnectionsService;
        $agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_A, self::SPACE_B];
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_OF_A_ACCOUNT_ID] = [self::SPACE_A];
        $this->addPermission(AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $this->addPermission(AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_DRAFT);
    }

    public function testARootReleasedToASpaceTheConnectionIsNotSharedWithWorksThereWithFilesAloneAsTheConnectionOnThatRoot(): void
    {
        $rootA = $this->attachRoot('root-a');
        $this->attachRoot('root-b');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);

        $driveRootsOnlyRelease = $this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A);
        self::assertNotNull($driveRootsOnlyRelease, 'the space gets a release for its released roots');
        self::assertTrue($driveRootsOnlyRelease->isDriveRootsOnly());
        self::assertSame('FILES:SEND_BY_RULE', $driveRootsOnlyRelease->capabilityCeilings->fingerprintText(), 'FILES alone, as the connection without a level');
        self::assertNull($driveRootsOnlyRelease->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'no fixed cap');
        self::assertSame("DRIVE_ROOTS_ONLY:FILES\nFOLDER:root-a", $driveRootsOnlyRelease->scopeBoundaries->fingerprintText());
        self::assertFalse($driveRootsOnlyRelease->scopeBoundaries->hasUnreadableBoundary(), 'the marker is a known kind');
        self::assertSame(['root-a'], $this->allowedRootIdsOfMemberOfA(), 'root-b follows the connection, which is not shared with A');
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $this->effectiveLevelOfMemberOfA(AgentConnectionPermission::CAPABILITY_MAIL), 'no mail goes along');
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $this->effectiveLevelOfMemberOfA(AgentConnectionPermission::CAPABILITY_FILES), 'the connection\'s level');
        self::assertSame(AgentConnectionsService::VISIBILITY_OWNER_ONLY, $this->connectionsService()->getVisibility($this->agentConnection), 'released roots do not share the connection');
        self::assertNull($this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_B), 'no other space gets anything');
    }

    public function testTheChosenFilesLevelHoldsForEveryRootOfTheSpaceAndNeverExceedsTheConnectionsOwnLevel(): void
    {
        $rootA = $this->attachRoot('root-a');
        $rootB = $this->attachRoot('root-b');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_DRAFT);
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootB, self::SPACE_A, self::OWNER_ACCOUNT_ID);

        $driveRootsOnlyRelease = $this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A);
        self::assertSame('FILES:DRAFT', $driveRootsOnlyRelease?->capabilityCeilings->fingerprintText(), 'a release without a level keeps the stored one');
        self::assertSame("DRIVE_ROOTS_ONLY:FILES\nFOLDER:root-a\nFOLDER:root-b", $driveRootsOnlyRelease->scopeBoundaries->fingerprintText(), 'one release per space, one folder line per root');
        self::assertCount(1, $this->connectionsService()->findActiveReleasesOfConnection($this->agentConnection)->getElements(), 'the release is changed in place');

        try {
            $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootB, self::SPACE_A, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_SEND_BY_RULE);
            self::fail('a level above the connection’s FILES level is refused, as for a place');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('above the FILES level of the connection', $refused->getMessage());
        }
        self::assertSame('FILES:DRAFT', $driveRootsOnlyRelease->capabilityCeilings->fingerprintText(), 'a refused level changes nothing');

        try {
            $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootB, self::SPACE_A, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_OFF);
            self::fail('OFF is no level to release a root at');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('filesLevel', $refused->getMessage());
        }
    }

    public function testTheReleaseGoesWithTheLastRootAndAFollowingRootLeavesIt(): void
    {
        $rootA = $this->attachRoot('root-a');
        $rootB = $this->attachRoot('root-b');
        $releaseOfA = $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootB, self::SPACE_A, self::OWNER_ACCOUNT_ID);

        $this->driveReleasesService->followConnectionSharing($this->agentConnection, $rootB, self::OWNER_ACCOUNT_ID);
        self::assertSame("DRIVE_ROOTS_ONLY:FILES\nFOLDER:root-a", $this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A)?->scopeBoundaries->fingerprintText());
        self::assertSame(['root-a'], $this->allowedRootIdsOfMemberOfA(), 'a root that follows the connection is not in a roots-only release');

        $this->driveReleasesService->revokeRootRelease($this->agentConnection, $releaseOfA, self::OWNER_ACCOUNT_ID, false);
        self::assertNull($this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A), 'no root left: the release is revoked');
        self::assertNull($this->allowedRootIdsOfMemberOfA(), 'the space no longer reaches the connection');
        self::assertStringContainsString('taken back', (string)end($this->connectionsService()->recordedSettingChanges));
    }

    public function testAShareOfTheWholeConnectionReplacesTheRootsOnlyReleaseAndIsNeverTouchedByARootRelease(): void
    {
        $rootA = $this->attachRoot('root-a');
        $this->attachRoot('root-b');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $this->connectionsService()->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_AGENT_SPACE, self::OWNER_ACCOUNT_ID, self::SPACE_A, [AgentConnectionPermission::CAPABILITY_MAIL]);

        $wholeShare = $this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A);
        self::assertFalse($wholeShare?->isDriveRootsOnly());
        self::assertSame('MAIL:READ', $wholeShare->capabilityCeilings->fingerprintText(), 'only the named capability, at most READ');
        self::assertCount(1, $this->connectionsService()->findActiveReleasesOfConnection($this->agentConnection)->getElements());
        self::assertSame(AgentConnectionsService::VISIBILITY_AGENT_SPACE, $this->connectionsService()->getVisibility($this->agentConnection));

        $this->driveReleasesService->syncDriveRootsOnlyRelease($this->agentConnection, self::SPACE_A, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_DRAFT);
        self::assertSame($wholeShare, $this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A), 'a root release never changes a whole share');
        self::assertSame('MAIL:READ', $wholeShare->capabilityCeilings->fingerprintText());
    }

    public function testOnlyForTheOwnerEndsTheWholeSharesAndKeepsTheReleasedRoots(): void
    {
        $rootA = $this->attachRoot('root-a');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $this->connectionsService()->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_AGENT_SPACE, self::OWNER_ACCOUNT_ID, self::SPACE_B, [AgentConnectionPermission::CAPABILITY_FILES]);

        $this->connectionsService()->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_OWNER_ONLY, self::OWNER_ACCOUNT_ID);
        self::assertNull($this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_B));
        self::assertTrue($this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A)?->isDriveRootsOnly(), 'the released root keeps working');
        self::assertSame(['root-a'], $this->allowedRootIdsOfMemberOfA());
    }

    public function testWhenTheWholeShareOfASpaceEndsItsReleasedRootsKeepWorkingThere(): void
    {
        $rootA = $this->attachRoot('root-a');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_DRAFT);
        $this->connectionsService()->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_AGENT_SPACE, self::OWNER_ACCOUNT_ID, self::SPACE_A, [AgentConnectionPermission::CAPABILITY_MAIL]);
        self::assertFalse($this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A)?->isDriveRootsOnly(), 'the whole share replaced it');

        $this->connectionsService()->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_OWNER_ONLY, self::OWNER_ACCOUNT_ID);
        $restoredRelease = $this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A);
        self::assertTrue($restoredRelease?->isDriveRootsOnly(), 'the released root is written again for its space');
        self::assertSame('FILES:READ', $restoredRelease->capabilityCeilings->fingerprintText(), 'a new release starts at READ');
        self::assertSame(['root-a'], $this->allowedRootIdsOfMemberOfA());
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $this->effectiveLevelOfMemberOfA(AgentConnectionPermission::CAPABILITY_MAIL), 'the mail of the whole share is gone');
    }

    public function testAConnectionWithoutFilesGivesNoSpaceAReleaseForItsRoots(): void
    {
        $this->connectionsService()->permissions = new AgentConnectionPermissions();
        $this->addPermission(AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::LEVEL_OFF);
        $rootA = $this->attachRoot('root-a');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        self::assertNull($this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A), 'a release that grants nothing is not stored');
    }

    public function testSharingNamesItsCapabilities(): void
    {
        $agentConnectionsService = $this->connectionsService();
        self::assertNull($agentConnectionsService->buildReadCeilingsOfCapabilities($this->agentConnection, null), 'null keeps the default of before');
        self::assertSame("FILES:READ\nMAIL:READ", $agentConnectionsService->buildReadCeilingsOfCapabilities($this->agentConnection, ['files', AgentConnectionPermission::CAPABILITY_MAIL])?->fingerprintText());
        foreach ([[], [AgentConnectionPermission::CAPABILITY_CALENDAR]] as $sharedCapabilities) {
            try {
                $agentConnectionsService->buildReadCeilingsOfCapabilities($this->agentConnection, $sharedCapabilities);
                self::fail('nothing to share, or a capability the connection does not have');
            } catch (AgentConnectionRefusedException $refused) {
                self::assertStringContainsString('sharedCapabilities', $refused->getMessage());
            }
        }
    }

    public function testTheMarkerOfARootsOnlyReleaseIsNeverTakenFromARequest(): void
    {
        $requestBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_DRIVE_ROOTS_ONLY, AgentConnectionScopeBoundary::DRIVE_ROOTS_ONLY_VALUE),
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER, 'root-a')
        );
        self::assertSame('FOLDER:root-a', $requestBoundaries->normalized()->fingerprintText());
        $storedBoundaries = AgentConnectionScopeBoundaries::forDriveRootsOnly(['root-a']);
        self::assertTrue($requestBoundaries->normalized()->withSystemBoundariesOf($storedBoundaries)->isDriveRootsOnly(), 'a stored marker stays');
        $wholeShare = AgentConnectionRelease::newInstance();
        $wholeShare->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        self::assertFalse($wholeShare->isDriveRootsOnly(), 'a release without boundaries is a whole share');
    }

    protected function attachRoot(string $itemId): AgentConnectionDriveRoot
    {
        return $this->driveReleasesService->addRoot($this->agentConnection, $itemId, self::OWNER_ACCOUNT_ID, AgentConnectionDriveRoot::WAY_PERSON_ROOT);
    }

    protected function connectionsService(): DriveRootSpacesAgentConnectionsService
    {
        return $this->driveReleasesService->inMemoryConnectionsService;
    }

    protected function addPermission(string $capability, string $level): void
    {
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = count($this->connectionsService()->permissions->getElements()) + 1;
        $agentConnectionPermission->capability = $capability;
        $agentConnectionPermission->level = $level;
        $this->connectionsService()->permissions->add($agentConnectionPermission);
    }

    protected function effectiveLevelOfMemberOfA(string $capability): string
    {
        return $this->connectionsService()->getEffectiveLevel($this->agentConnection, $capability, self::MEMBER_OF_A_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_A));
    }

    /** @return string[]|null the roots the member of space A reaches for FILES; null when it does not reach the connection */
    protected function allowedRootIdsOfMemberOfA(): ?array
    {
        $agentConnectionReach = AgentConnectionReach::inSpace(self::SPACE_A);
        $agentConnectionAccess = $this->connectionsService()->getAccessOfAccount($this->agentConnection, self::MEMBER_OF_A_ACCOUNT_ID, $agentConnectionReach, AgentConnectionPermission::CAPABILITY_FILES);
        if ($agentConnectionAccess === null || $this->effectiveLevelOfMemberOfA(AgentConnectionPermission::CAPABILITY_FILES) === AgentConnectionPermission::LEVEL_OFF) {
            return null;
        }
        return $agentConnectionAccess->getAllowedBoundaryValues($this->agentConnection, AgentConnectionDriveScopeService::BOUNDARY_KIND_FOLDER) ?? [];
    }
}
