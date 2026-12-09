<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootReleases;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionReleases;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\DriveRootSpacesAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDriveReleasesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A team share of a connected-drive place follows the connection: a share written at the connection's FILES level, or
 * without a level, is stored "as the connection" and the agent works in the space with the connection's level of the
 * moment, up and down; a share below it is a fixed cap that stays; a share above it is refused. A share stored before
 * (a fixed snapshot of the connection's level of that day) is never changed by itself: the conversion lists it and
 * lets it follow only when asked, once.
 */
class AgentConnectionTeamShareFollowsConnectionTest extends UnitTestCase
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
        $agentConnectionsService = $this->connectionsService();
        $agentConnectionsService->connectionsById[41] = $this->agentConnection;
        // a team drive: its account is for the team (a personal account never acts alone in a space)
        $agentConnectionsService->purposesByConnectionId[41] = AgentConnection::PURPOSE_TEAM;
        $agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_A, self::SPACE_B];
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_OF_A_ACCOUNT_ID] = [self::SPACE_A];
        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
    }

    public function testAShareAtTheConnectionsLevelOrWithoutALevelIsStoredAsTheConnection(): void
    {
        $rootA = $this->attachRoot('root-a');
        $rootB = $this->attachRoot('root-b');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        self::assertNull($this->teamShareOfA()->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'equal to the connection: as the connection');

        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootB, self::SPACE_B, self::OWNER_ACCOUNT_ID);
        self::assertNull($this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_B)?->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'a new share without a level: as the connection');

        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID, 'write_with_approval');
        self::assertNull($this->teamShareOfA()->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'the level is read in any case');
    }

    public function testAShareBelowTheConnectionIsAFixedCapAndALevelAboveIsRefused(): void
    {
        $rootA = $this->attachRoot('root-a');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_READ);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->teamShareOfA()->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES));

        try {
            $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL);
            self::fail('a level above the connection is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('a team share is never above its connection', $refused->getMessage());
        }
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->teamShareOfA()->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'the refusal changed nothing');

        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->teamShareOfA()->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'without a level the fixed cap is kept');

        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        self::assertNull($this->teamShareOfA()->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'set to the connection\'s level again: it follows');
    }

    public function testAShareAsTheConnectionFollowsItUpAndDownAndAFixedShareStays(): void
    {
        $rootA = $this->attachRoot('root-a');
        $rootB = $this->attachRoot('root-b');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootB, self::SPACE_B, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_DRAFT);
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $this->effectiveFilesLevelOfMemberOfA());

        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_SEND_BY_RULE);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $this->effectiveFilesLevelOfMemberOfA(), 'up with the connection');
        self::assertSame([AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionPermission::LEVEL_DRAFT], $this->effectiveTeamFilesLevelsOfAAndB(), 'the fixed share stays at its cap');

        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_READ);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->effectiveFilesLevelOfMemberOfA(), 'down with the connection');
        self::assertSame([AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::LEVEL_READ], $this->effectiveTeamFilesLevelsOfAAndB(), 'a fixed cap above the connection is capped at read time');
        self::assertSame(AgentConnectionPermission::LEVEL_DRAFT, $this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_B)?->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'and its stored level stays');

        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_OFF);
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $this->effectiveFilesLevelOfMemberOfA());
        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL);
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, $this->effectiveFilesLevelOfMemberOfA(), 'back up after OFF');
    }

    public function testTheDriveAnswerSaysWhetherAShareIsAsTheConnectionAndWhatTheAgentWorksWithOnEachRoot(): void
    {
        $rootA = $this->attachRoot('root-a');
        $rootB = $this->attachRoot('root-b');
        $rootB->filesLevel = AgentConnectionPermission::LEVEL_READ;
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootB, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_B, self::OWNER_ACCOUNT_ID, AgentConnectionPermission::LEVEL_DRAFT);

        $rootReleases = $this->filledRootReleases();
        $levelsBySpaceAndRoot = [];
        foreach ($rootReleases->getElements() as $rootRelease) {
            $levelsBySpaceAndRoot[$rootRelease->agentSpaceId . '/' . $rootRelease->agentConnectionDriveRootId] = [$rootRelease->teamFilesLevel, $rootRelease->effectiveTeamFilesLevel];
        }
        self::assertSame([
            self::SPACE_A . '/' . $rootA->id => [null, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL],
            self::SPACE_A . '/' . $rootB->id => [null, AgentConnectionPermission::LEVEL_READ],
            self::SPACE_B . '/' . $rootA->id => [AgentConnectionPermission::LEVEL_DRAFT, AgentConnectionPermission::LEVEL_DRAFT],
        ], $levelsBySpaceAndRoot, 'as the connection (null) or fixed, and the place level lowers the effective one');

        $this->connectionsService()->releases = new AgentConnectionReleases();
        foreach ($this->filledRootReleases()->getElements() as $rootRelease) {
            self::assertNull($rootRelease->teamFilesLevel);
            self::assertSame(AgentConnectionPermission::LEVEL_OFF, $rootRelease->effectiveTeamFilesLevel, 'no release of the connection stands: not in effect');
        }
    }

    public function testAShareStoredBeforeIsNeverChangedByItselfAndTheConversionTurnsItOnceIntoFollowing(): void
    {
        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_READ);
        $legacyShare = $this->storeTeamShare(self::SPACE_A, AgentConnectionPermission::LEVEL_READ, ['root-a']);
        $belowShare = $this->storeTeamShare(self::SPACE_B, AgentConnectionPermission::LEVEL_READ, ['root-b']);
        $belowShare->agentConnectionId = 42;
        $otherConnection = clone $this->agentConnection;
        $otherConnection->id = 42;
        $this->connectionsService()->connectionsById[42] = $otherConnection;

        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->effectiveFilesLevelOfMemberOfA(), 'an old share is a fixed cap: nothing changes by itself');
        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_READ);

        $listedShares = $this->connectionsService()->findTeamSharesAtTheirConnectionsLevel();
        self::assertCount(2, $listedShares->getElements(), 'both stored at the level of their connection (the permissions of the test are shared)');
        self::assertCount(1, $this->connectionsService()->findTeamSharesAtTheirConnectionsLevel(41)->getElements(), 'one connection only');
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $legacyShare->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'listing writes nothing');

        self::assertTrue($this->connectionsService()->makeTeamShareFollowConnection($this->agentConnection, $legacyShare, self::OWNER_ACCOUNT_ID));
        self::assertNull($legacyShare->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES));
        self::assertTrue($legacyShare->capabilityCeilings->isMainForCapability(AgentConnectionPermission::CAPABILITY_FILES), 'the main mark is kept');
        self::assertFalse($this->connectionsService()->makeTeamShareFollowConnection($this->agentConnection, $legacyShare, self::OWNER_ACCOUNT_ID), 'a second time writes nothing');
        self::assertFalse($this->connectionsService()->makeTeamShareFollowConnection($this->agentConnection, $belowShare, self::OWNER_ACCOUNT_ID), 'a share of another connection is not changed through this one');
        self::assertCount(0, $this->connectionsService()->findTeamSharesAtTheirConnectionsLevel(41)->getElements(), 'idempotent: nothing left to list');

        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $this->effectiveFilesLevelOfMemberOfA(), 'the converted share follows the connection up');
        self::assertCount(0, $this->connectionsService()->findTeamSharesAtTheirConnectionsLevel()->getElements(), 'a share below its connection\'s level of now is an explicit cap and is never listed');
    }

    public function testTheShareRestoredWhenOnlyForMeEndsAWholeShareStaysAtAFixedReadAlsoAtAConnectionOnRead(): void
    {
        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_READ);
        $rootA = $this->attachRoot('root-a');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $this->connectionsService()->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_AGENT_SPACE, self::OWNER_ACCOUNT_ID, self::SPACE_A, [AgentConnectionPermission::CAPABILITY_FILES]);
        self::assertFalse($this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A)?->isDriveRootsOnly(), 'the whole share replaced the team share');

        $this->connectionsService()->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_OWNER_ONLY, self::OWNER_ACCOUNT_ID);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->teamShareOfA()->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'a fixed READ, not as the connection');

        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->effectiveFilesLevelOfMemberOfA(), 'a later raise of the connection does not reach the restored share');
    }

    public function testAWholeShareIsNeverListedOrConverted(): void
    {
        $this->setConnectionFilesLevel(AgentConnectionPermission::LEVEL_READ);
        $wholeShare = AgentConnectionRelease::newInstance();
        $wholeShare->agentConnectionId = 41;
        $wholeShare->agentSpaceId = self::SPACE_A;
        $wholeShare->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $this->connectionsService()->releases->add($wholeShare);

        self::assertCount(0, $this->connectionsService()->findTeamSharesAtTheirConnectionsLevel()->getElements());
        self::assertFalse($this->connectionsService()->makeTeamShareFollowConnection($this->agentConnection, $wholeShare, self::OWNER_ACCOUNT_ID));
        self::assertSame('FILES:READ', $wholeShare->capabilityCeilings->fingerprintText());
    }

    /**
     * A team share as it was stored before shares followed their connection: FILES at a fixed level, the main mark set
     *
     * @param string[] $driveRootItemIds
     */
    protected function storeTeamShare(int $agentSpaceId, string $filesLevel, array $driveRootItemIds): AgentConnectionRelease
    {
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->id = 900 + $agentSpaceId;
        $agentConnectionRelease->agentConnectionId = 41;
        $agentConnectionRelease->agentSpaceId = $agentSpaceId;
        $agentConnectionRelease->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => $filesLevel])
            ->withMainCapability(AgentConnectionPermission::CAPABILITY_FILES, true);
        $agentConnectionRelease->scopeBoundaries = AgentConnectionScopeBoundaries::forDriveRootsOnly($driveRootItemIds);
        $this->connectionsService()->releases->add($agentConnectionRelease);
        return $agentConnectionRelease;
    }

    protected function filledRootReleases(): AgentConnectionDriveRootReleases
    {
        $rootReleases = $this->driveReleasesService->findRootReleasesOfConnection($this->agentConnection);
        $this->driveReleasesService->fillTeamFilesLevels($this->agentConnection, $rootReleases, $this->driveReleasesService->findRootsOfConnection($this->agentConnection));
        return $rootReleases;
    }

    /** @return string[] the effective FILES level of root A in space A and of root B in space B */
    protected function effectiveTeamFilesLevelsOfAAndB(): array
    {
        $effectiveLevels = [];
        foreach ($this->filledRootReleases()->getElements() as $rootRelease) {
            $effectiveLevels[] = (string)$rootRelease->effectiveTeamFilesLevel;
        }
        return $effectiveLevels;
    }

    protected function teamShareOfA(): AgentConnectionRelease
    {
        $teamShare = $this->connectionsService()->findActiveReleaseToAgentSpace(self::SPACE_A);
        self::assertNotNull($teamShare);
        self::assertTrue($teamShare->isDriveRootsOnly());
        return $teamShare;
    }

    protected function attachRoot(string $itemId): AgentConnectionDriveRoot
    {
        return $this->driveReleasesService->addRoot($this->agentConnection, $itemId, self::OWNER_ACCOUNT_ID, AgentConnectionDriveRoot::WAY_PERSON_ROOT);
    }

    protected function connectionsService(): DriveRootSpacesAgentConnectionsService
    {
        return $this->driveReleasesService->inMemoryConnectionsService;
    }

    /** The connection's own FILES level, as a level change in the connection settings writes it */
    protected function setConnectionFilesLevel(string $level): void
    {
        foreach ($this->connectionsService()->permissions->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === AgentConnectionPermission::CAPABILITY_FILES) {
                $agentConnectionPermission->level = $level;
                return;
            }
        }
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_FILES;
        $agentConnectionPermission->level = $level;
        $this->connectionsService()->permissions->add($agentConnectionPermission);
    }

    protected function effectiveFilesLevelOfMemberOfA(): string
    {
        return $this->connectionsService()->getEffectiveLevel($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, self::MEMBER_OF_A_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_A));
    }
}
