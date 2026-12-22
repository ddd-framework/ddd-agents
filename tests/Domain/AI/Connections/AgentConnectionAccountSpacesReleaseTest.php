<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\AccountSpacesBoardAgentConnectionsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use LogicException;

/**
 * A release of a connection to every space an account may share it with ({@see AgentConnectionRelease::TARGET_ACCOUNT_SPACES}):
 * resolved when it is read through the host hook (a space created later is covered without a new row; a hook that
 * leaves a space out or throws covers nothing there), a release to one space defines its space in both directions,
 * revoking it leaves the releases to single spaces, and the main mark, the shared spaces, the team shares of drive
 * roots and a root of the whole account know it. Rows of before read as before.
 */
class AgentConnectionAccountSpacesReleaseTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 4;
    protected const int MEMBER_ACCOUNT_ID = 5;
    protected const int SPACE_A = 13;
    protected const int SPACE_B = 14;
    protected const int SPACE_CREATED_LATER = 15;

    protected AccountSpacesBoardAgentConnectionsService $agentConnectionsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agentConnectionsService = new AccountSpacesBoardAgentConnectionsService();
        $this->agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_A, self::SPACE_B];
        $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::SPACE_A, self::SPACE_B, self::SPACE_CREATED_LATER];
        $this->agentConnection = $this->createConnection(61, 'Team drive');
        foreach ([AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::CAPABILITY_MAIL] as $permissionNumber => $capability) {
            $agentConnectionPermission = AgentConnectionPermission::newInstance();
            $agentConnectionPermission->id = $permissionNumber + 1;
            $agentConnectionPermission->capability = $capability;
            $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL;
            $this->agentConnectionsService->permissions->add($agentConnectionPermission);
        }
    }

    public function testTheReleaseCoversEverySpaceTheHookNamesAlsoOneCreatedAfterIt(): void
    {
        $accountSpacesRelease = $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_READ);

        self::assertSame(AgentConnectionRelease::TARGET_ACCOUNT_SPACES, $accountSpacesRelease->targetType);
        self::assertNull($accountSpacesRelease->agentSpaceId, 'stored without a space');
        self::assertSame(self::OWNER_ACCOUNT_ID, $accountSpacesRelease->findAccountIdWhoseSpacesAreCovered());
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn(self::SPACE_A));
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn(self::SPACE_B));
        self::assertNull($this->accessIn(self::SPACE_CREATED_LATER), 'a space the account may not share with yet is not covered');
        self::assertNull($this->agentConnectionsService->getAccessOfAccount($this->agentConnection, 77, AgentConnectionReach::inSpace(self::SPACE_A), AgentConnectionPermission::CAPABILITY_FILES), 'membership still gates');
        self::assertSame(AgentConnectionsService::VISIBILITY_AGENT_SPACE, $this->agentConnectionsService->getVisibility($this->agentConnection));

        $releaseCount = $this->agentConnectionsService->releases->count();
        $this->agentConnectionsService->shareableAgentSpaceIds[] = self::SPACE_CREATED_LATER;
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn(self::SPACE_CREATED_LATER), 'the new space is covered when it is read');
        self::assertSame($releaseCount, $this->agentConnectionsService->releases->count(), 'without a new release row');
        self::assertSame([self::SPACE_A, self::SPACE_B, self::SPACE_CREATED_LATER], $this->agentConnectionsService->findWholeShareAgentSpaceIds($this->agentConnection));
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $this->agentConnectionsService->getAccessOfAccount($this->agentConnection, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_A), AgentConnectionPermission::CAPABILITY_MAIL)?->getCeiling(AgentConnectionPermission::CAPABILITY_MAIL), 'a capability not named is not shared');
    }

    public function testAnAccountWithoutAnySpaceYetReleasesToItsSpacesAndASpaceCreatedOnFirstUseIsCovered(): void
    {
        $this->agentConnectionsService->shareableAgentSpaceIds = [];
        $accountSpacesRelease = $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_READ);

        self::assertTrue($accountSpacesRelease->isActive(), 'no refusal for an account without a space');
        self::assertSame([], $this->agentConnectionsService->findWholeShareAgentSpaceIds($this->agentConnection), 'nothing covered yet');
        self::assertNull($this->accessIn(self::SPACE_A));

        $this->agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_A];
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn(self::SPACE_A), 'the space created on first use is covered without a new release');
        self::assertSame(AgentConnectionsService::VISIBILITY_AGENT_SPACE, $this->agentConnectionsService->getVisibility($this->agentConnection));
    }

    public function testEveryReadOfOneSpaceAsksOnlyTheOneSpaceHookNeverTheListOfEveryCoveredSpace(): void
    {
        $files = AgentConnectionPermission::CAPABILITY_FILES;
        $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_READ);
        $this->agentConnectionsService->hostAnswersOneSpaceOnly = true;
        $this->agentConnectionsService->hostCoveredAgentSpaceIds = [self::SPACE_A, self::SPACE_CREATED_LATER];
        $this->agentConnectionsService->coverageListCount = 0;

        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn(self::SPACE_A), 'the access in a space');
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn(self::SPACE_CREATED_LATER), 'a space the account-wide list would not even name');
        self::assertNull($this->accessIn(self::SPACE_B), 'the host says no for this space');
        self::assertCount(1, $this->agentConnectionsService->findEffectiveReleasesToAgentSpace(self::SPACE_A)->getElements());
        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->agentConnection, self::SPACE_A, $files, true, self::OWNER_ACCOUNT_ID);
        self::assertSame($this->agentConnection, $this->agentConnectionsService->findMainConnectionOfAgentSpace(self::SPACE_A, $files, $this->agentConnection));
        self::assertNotNull($this->agentConnectionsService->findEffectiveReleasesOfConnection($this->agentConnection, self::SPACE_A)->first());
        self::assertSame(0, $this->agentConnectionsService->coverageListCount, 'no read of one space listed every covered space');
        self::assertGreaterThan(0, $this->agentConnectionsService->coverageSingleCount);

        $this->agentConnectionsService->accountIdsWhoseSpacesMayIncludeAgentSpace = [99];
        self::assertCount(0, $this->agentConnectionsService->findEffectiveReleasesToAgentSpace(self::SPACE_A)->getElements(), 'only the releases of the accounts the host names are loaded');
        $this->agentConnectionsService->accountIdsWhoseSpacesMayIncludeAgentSpace = [self::OWNER_ACCOUNT_ID];
        self::assertCount(1, $this->agentConnectionsService->findEffectiveReleasesToAgentSpace(self::SPACE_A)->getElements());
    }

    public function testTheManagementViewTestsOnlyTheReadersSpacesWhenTheHostNamesThemWithTheSameAnswer(): void
    {
        $otherOwnerAccountId = 8;
        $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_READ);
        $otherConnection = $this->createConnection(62, 'Archive drive');
        $otherConnection->accountId = $otherOwnerAccountId;
        $this->agentConnectionsService->releaseToAccountSpaces($otherConnection, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), $otherOwnerAccountId);
        // a release of the whole connection to space A defines it there: the other connection reaches A only through it
        $this->agentConnectionsService->releaseToAgentSpace($otherConnection, self::SPACE_A, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), $otherOwnerAccountId);
        $managementReach = AgentConnectionReach::acrossMemberSpaces();

        $answersByMemberSpaces = [];
        foreach ([[self::SPACE_A], [self::SPACE_B], [self::SPACE_A, self::SPACE_B], [self::SPACE_CREATED_LATER], []] as $memberAgentSpaceIds) {
            $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = $memberAgentSpaceIds;
            $answersByMemberSpaces[] = $this->agentConnectionsService->findConnectionIdsReachedThroughAccountSpacesReleasesForTest(self::MEMBER_ACCOUNT_ID, $managementReach);
        }
        self::assertSame([[61], [61, 62], [61, 62], [], []], $answersByMemberSpaces, 'the listing path (no host answer)');
        self::assertGreaterThan(0, $this->agentConnectionsService->coverageListCount);

        // the host names the account's spaces (one too many, which the membership gate drops) and the granting accounts
        $this->agentConnectionsService->allMemberAgentSpaceIdsOfAccount = [self::SPACE_A, self::SPACE_B, self::SPACE_CREATED_LATER, 99];
        $this->agentConnectionsService->accountIdsWhoseSpacesMayIncludeAgentSpace = [self::OWNER_ACCOUNT_ID, $otherOwnerAccountId];
        $this->agentConnectionsService->hostAnswersOneSpaceOnly = true;
        $this->agentConnectionsService->hostCoveredAgentSpaceIds = [self::SPACE_A, self::SPACE_B];
        $this->agentConnectionsService->coverageListCount = 0;
        $this->agentConnectionsService->accountSpacesReleaseLoads = [];
        $narrowedAnswersByMemberSpaces = [];
        foreach ([[self::SPACE_A], [self::SPACE_B], [self::SPACE_A, self::SPACE_B], [self::SPACE_CREATED_LATER], []] as $memberAgentSpaceIds) {
            $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = $memberAgentSpaceIds;
            $narrowedAnswersByMemberSpaces[] = $this->agentConnectionsService->findConnectionIdsReachedThroughAccountSpacesReleasesForTest(self::MEMBER_ACCOUNT_ID, $managementReach);
        }
        self::assertSame($answersByMemberSpaces, $narrowedAnswersByMemberSpaces, 'the same answer');
        self::assertSame(0, $this->agentConnectionsService->coverageListCount, 'no release listed every space it covers');
        self::assertNotContains(null, $this->agentConnectionsService->accountSpacesReleaseLoads, 'only the releases of the named accounts were loaded');
        self::assertCount(4, $this->agentConnectionsService->accountSpacesReleaseLoads, 'one load per read with a member space, none for a reader without one');

        // without the narrowing hook every such release is loaded, still tested per member space only
        $this->agentConnectionsService->accountIdsWhoseSpacesMayIncludeAgentSpace = null;
        $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::SPACE_A];
        self::assertSame([61], $this->agentConnectionsService->findConnectionIdsReachedThroughAccountSpacesReleasesForTest(self::MEMBER_ACCOUNT_ID, $managementReach));
        self::assertSame(0, $this->agentConnectionsService->coverageListCount);

        // a granting account the host leaves out is not loaded; a hook that throws reaches nothing (fail closed)
        $this->agentConnectionsService->accountIdsWhoseSpacesMayIncludeAgentSpace = [$otherOwnerAccountId];
        $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::SPACE_B];
        self::assertSame([62], $this->agentConnectionsService->findConnectionIdsReachedThroughAccountSpacesReleasesForTest(self::MEMBER_ACCOUNT_ID, $managementReach));
        $this->agentConnectionsService->allMemberAgentSpaceIdsThrow = true;
        self::assertSame([], $this->agentConnectionsService->findConnectionIdsReachedThroughAccountSpacesReleasesForTest(self::MEMBER_ACCOUNT_ID, $managementReach));
    }

    public function testTheMainMarkOfACoveredSpaceIsWrittenOnTheReleaseLoadedByItsId(): void
    {
        $files = AgentConnectionPermission::CAPABILITY_FILES;
        $accountSpacesRelease = $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_READ);
        $this->agentConnectionsService->accountIdsWhoseSpacesMayIncludeAgentSpace = [self::OWNER_ACCOUNT_ID];
        $this->agentConnectionsService->accountSpacesReleaseLoads = [];
        $this->agentConnectionsService->accountSpacesReleaseIdLoads = [];

        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->agentConnection, self::SPACE_B, $files, true, self::OWNER_ACCOUNT_ID);

        self::assertSame([self::SPACE_B], $this->storedMainSpacesOf($accountSpacesRelease, $files));
        self::assertSame([(int)$accountSpacesRelease->id], $this->agentConnectionsService->accountSpacesReleaseIdLoads, 'the one stored release, by its id');
        self::assertNotContains(null, $this->agentConnectionsService->accountSpacesReleaseLoads, 'never every release of the installation');

        $this->agentConnectionsService->revokeAccountSpacesRelease($this->agentConnection, self::OWNER_ACCOUNT_ID);
        $projectionOfARevokedRelease = $accountSpacesRelease->projectedToAgentSpace(self::SPACE_A);
        $this->agentConnectionsService->writeMainMarkOfReleaseForTest($projectionOfARevokedRelease, $files, true, self::SPACE_A);
        self::assertSame([self::SPACE_B], $this->storedMainSpacesOf($accountSpacesRelease, $files), 'a revoked release is not written');
    }

    public function testAHookThatLeavesASpaceOutOrThrowsCoversNothingThere(): void
    {
        $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_READ);

        $this->agentConnectionsService->coverageRefusedAgentSpaceIds = [self::SPACE_B];
        self::assertNull($this->accessIn(self::SPACE_B), 'the hook says no: not covered');
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn(self::SPACE_A));

        $this->agentConnectionsService->coverageThrows = true;
        self::assertNull($this->accessIn(self::SPACE_A), 'a throwing hook covers nothing (fail closed)');
        self::assertSame([], $this->agentConnectionsService->findWholeShareAgentSpaceIds($this->agentConnection));
        self::assertNull($this->agentConnectionsService->findMainConnectionOfAgentSpace(self::SPACE_A, AgentConnectionPermission::CAPABILITY_FILES, $this->agentConnection));
    }

    public function testOnlyAnAccountThatMayShareWithASpaceCreatesItWithTheCeilingsOfASingleRelease(): void
    {
        try {
            $this->agentConnectionsService->releaseToAccountSpaces($this->agentConnection, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::MEMBER_ACCOUNT_ID);
            self::fail('not the owner: may not release it to its spaces');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('cannot release this connection to its spaces', $refused->getMessage());
        }
        try {
            $this->agentConnectionsService->releaseToAccountSpaces($this->agentConnection, AgentConnectionCapabilityCeilings::fromLevelsByCapability([]), self::OWNER_ACCOUNT_ID);
            self::fail('nothing named is nothing shared');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('capabilityCeilings', $refused->getMessage());
        }
        $this->agentConnectionsService->capabilityLevelCeilings = [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ];
        $accountSpacesRelease = $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $accountSpacesRelease->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'lowered to what the application allows');

        $this->agentConnectionsService->capabilityLevelCeilings = [];
        $replacingRelease = $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        self::assertFalse($accountSpacesRelease->isActive(), 'one active release of this kind per connection: the former one is revoked');
        self::assertTrue($replacingRelease->isActive());
    }

    public function testAReleaseToOneSpaceDefinesThatSpaceInBothDirections(): void
    {
        $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $this->agentConnectionsService->releaseToAgentSpace($this->agentConnection, self::SPACE_A, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);

        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn(self::SPACE_A), 'lower rights in one space win there');
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $this->filesCeilingIn(self::SPACE_B), 'every other space keeps the release to every space');
        self::assertNotNull($this->agentConnectionsService->findActiveAccountSpacesReleaseOfConnection($this->agentConnection), 'a release to one space never revokes the release to every space');

        $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_READ);
        $this->agentConnectionsService->releaseToAgentSpace($this->agentConnection, self::SPACE_B, $this->filesCeilings(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL), self::OWNER_ACCOUNT_ID);
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $this->filesCeilingIn(self::SPACE_B), 'higher rights in one space win there too');
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn(self::SPACE_A), 'its own release, unchanged by the new release to every space');
        $effectiveReleases = $this->agentConnectionsService->findEffectiveReleasesOfConnection($this->agentConnection)->getElements();
        self::assertCount(2, $effectiveReleases, 'one release per space, no projection where a space has its own');
        foreach ($effectiveReleases as $effectiveRelease) {
            self::assertFalse($effectiveRelease->isProjection());
        }
    }

    public function testRevokingTheReleaseToEverySpaceLeavesTheReleasesToSingleSpaces(): void
    {
        $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $this->agentConnectionsService->releaseToAgentSpace($this->agentConnection, self::SPACE_A, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);

        $this->agentConnectionsService->revokeReleases($this->agentConnection, self::OWNER_ACCOUNT_ID, self::SPACE_A);
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $this->filesCeilingIn(self::SPACE_A), 'revoking one space leaves the release to every space, which covers it again');

        $this->agentConnectionsService->releaseToAgentSpace($this->agentConnection, self::SPACE_A, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);
        self::assertSame(1, $this->agentConnectionsService->revokeAccountSpacesRelease($this->agentConnection, self::OWNER_ACCOUNT_ID));
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn(self::SPACE_A), 'the release to one space stays');
        self::assertNull($this->accessIn(self::SPACE_B));
        self::assertSame(0, $this->agentConnectionsService->revokeAccountSpacesRelease($this->agentConnection, self::OWNER_ACCOUNT_ID), 'nothing left to revoke');
        self::assertStringContainsString('release to every space of the account taken back', implode("\n", $this->agentConnectionsService->recordedSettingChanges));
    }

    public function testTheMainMarkOfACoveredSpaceStandsPerSpaceOnTheReleaseToEverySpace(): void
    {
        $files = AgentConnectionPermission::CAPABILITY_FILES;
        $accountSpacesRelease = $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_READ);
        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->agentConnection, self::SPACE_B, $files, true, self::OWNER_ACCOUNT_ID);

        self::assertSame([self::SPACE_B], $this->storedMainSpacesOf($accountSpacesRelease, $files), 'the mark is kept per space on the stored release');
        self::assertFalse($accountSpacesRelease->isMainForCapability($files), 'the stored release itself is no main one of any single space');
        self::assertSame($this->agentConnection, $this->agentConnectionsService->findMainConnectionOfAgentSpace(self::SPACE_B, $files, $this->agentConnection));
        self::assertNull($this->agentConnectionsService->findMainConnectionOfAgentSpace(self::SPACE_A, $files, $this->agentConnection), 'another covered space has no main one');
        self::assertSame([self::SPACE_B], $this->agentConnectionsService->findMainMarksOfConnection($this->agentConnection, AgentConnectionReach::acrossMemberSpaces())->getAgentSpaceIdsOfCapability($files));

        $replacingRelease = $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        self::assertSame([self::SPACE_B], $this->storedMainSpacesOf($replacingRelease, $files), 'a release to every space written again keeps the main marks of its spaces');

        $otherConnection = $this->createConnection(62, 'Archive drive');
        $this->agentConnectionsService->releaseToAgentSpace($otherConnection, self::SPACE_B, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);
        $this->agentConnectionsService->setMainConnectionOfAgentSpace($otherConnection, self::SPACE_B, $files, true, self::OWNER_ACCOUNT_ID);
        self::assertSame([], $this->storedMainSpacesOf($replacingRelease, $files), 'one main per space: the mark of the release to every space is cleared there');
        self::assertSame($otherConnection, $this->agentConnectionsService->findMainConnectionOfAgentSpace(self::SPACE_B, $files, $this->agentConnection, $otherConnection));
    }

    public function testTeamSharesOfDriveRootsStandBesideItAndARootOfTheWholeAccountEndsEveryCoveredSpace(): void
    {
        $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_READ);
        $driveRootsOnlyRelease = $this->agentConnectionsService->writeDriveRootsOnlyRelease($this->agentConnection, self::SPACE_A, ['folder-a'], AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, self::OWNER_ACCOUNT_ID);
        self::assertNotNull($driveRootsOnlyRelease, 'a team share of roots is written beside the release to every space');
        $effectiveInSpaceA = $this->agentConnectionsService->findEffectiveReleasesOfConnection($this->agentConnection, self::SPACE_A)->getElements();
        self::assertCount(2, $effectiveInSpaceA, 'the team share does not shadow the release to every space');
        self::assertSame(AgentConnectionRelease::CEILING_AS_CONNECTION, $this->filesCeilingIn(self::SPACE_A), 'of the two the higher ceiling counts (the team share at the connection\'s level follows it)');
        self::assertSame([self::SPACE_A, self::SPACE_B], $this->agentConnectionsService->findWholeShareAgentSpaceIds($this->agentConnection), 'a team share is no share of the whole connection; the covered spaces are');

        $this->agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::newInstance()->withBoundary(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, AgentConnectionScopeBoundary::FOLDER_RULE_WHOLE_ACCOUNT, true);
        self::assertSame([], $this->agentConnectionsService->findWholeShareAgentSpaceIds($this->agentConnection), 'a root of the whole account stays with its owner: no space covered');
        self::assertNull($this->accessIn(self::SPACE_B));
    }

    public function testRowsOfBeforeReadAsBeforeAndAProjectionIsNeverWritten(): void
    {
        $oldRelease = AgentConnectionRelease::newInstance();
        $oldRelease->id = 300;
        $oldRelease->agentConnectionId = (int)$this->agentConnection->id;
        $oldRelease->agentSpaceId = self::SPACE_A;
        $oldRelease->capabilityCeilings = $this->filesCeilings(AgentConnectionPermission::LEVEL_READ);
        $this->agentConnectionsService->releases->add($oldRelease);

        self::assertSame(AgentConnectionRelease::TARGET_AGENT_SPACE, $oldRelease->targetType, 'the default kind of a row');
        self::assertFalse($oldRelease->isToAccountSpaces());
        self::assertNull($oldRelease->findAccountIdWhoseSpacesAreCovered());
        $effectiveReleases = $this->agentConnectionsService->findEffectiveReleasesOfConnection($this->agentConnection)->getElements();
        self::assertSame([$oldRelease], array_values($effectiveReleases), 'without a release to every space the stored releases are the answer');
        self::assertSame(0, $this->agentConnectionsService->coverageListCount, 'and the hook is never asked');
        self::assertNull($this->accessIn(self::SPACE_B));

        $accountSpacesRelease = $this->releaseToAccountSpaces(AgentConnectionPermission::LEVEL_READ);
        $projectedRelease = $accountSpacesRelease->projectedToAgentSpace(self::SPACE_B);
        self::assertTrue($projectedRelease->isProjection());
        self::assertSame((int)$accountSpacesRelease->id, $projectedRelease->projectedFromReleaseId);
        $this->expectException(LogicException::class);
        $this->agentConnectionsService->persistReleaseAsThePackageDoes($projectedRelease);
    }

    protected function releaseToAccountSpaces(string $filesLevel): AgentConnectionRelease
    {
        return $this->agentConnectionsService->releaseToAccountSpaces($this->agentConnection, $this->filesCeilings($filesLevel), self::OWNER_ACCOUNT_ID);
    }

    protected function filesCeilings(string $filesLevel): AgentConnectionCapabilityCeilings
    {
        return AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => $filesLevel]);
    }

    protected function accessIn(int $agentSpaceId): ?AgentConnectionAccess
    {
        return $this->agentConnectionsService->getAccessOfAccount($this->agentConnection, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace($agentSpaceId), AgentConnectionPermission::CAPABILITY_FILES);
    }

    protected function filesCeilingIn(int $agentSpaceId): ?string
    {
        return $this->accessIn($agentSpaceId)?->getCeiling(AgentConnectionPermission::CAPABILITY_FILES);
    }

    /** @return int[] */
    protected function storedMainSpacesOf(AgentConnectionRelease $agentConnectionRelease, string $capability): array
    {
        foreach ($agentConnectionRelease->capabilityCeilings?->getElements() ?? [] as $capabilityCeiling) {
            if ($capabilityCeiling->capability === $capability) {
                return $capabilityCeiling->mainInAgentSpaceIds;
            }
        }
        return [];
    }

    protected function createConnection(int $connectionId, string $displayName): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $connectionId;
        $agentConnection->displayName = $displayName;
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->agentConnectionsService->connectionsById[$connectionId] = $agentConnection;
        return $agentConnection;
    }
}
