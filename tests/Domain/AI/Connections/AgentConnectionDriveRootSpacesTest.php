<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionRootedDriveCall;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDriveReleasesService;
use DDD\Tests\Agents\Support\Connections\RecordingDriveRootsChangedListener;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The roots of a drive connection: the kind kept at attach time, the roots that ended (revoked by a person, lost at
 * the provider) staying stored and never used, and the release of a root to single agent spaces — what a space, a
 * person and the owner reach then, through the reach of an external space and through the gate of the document tools.
 */
class AgentConnectionDriveRootSpacesTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 4;
    protected const int MEMBER_OF_A_ACCOUNT_ID = 5;
    protected const int MEMBER_OF_B_ACCOUNT_ID = 6;
    protected const int SPACE_A = 13;
    protected const int SPACE_B = 14;

    protected InMemoryAgentConnectionDriveReleasesService $driveReleasesService;

    protected RecordingDriveRootsChangedListener $rootsChangedListener;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'drive-1', 'name' => 'Marketing', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => 'drive-1', 'version' => '1'],
            ['id' => 'root-a', 'name' => 'Team A', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'sub-a', 'name' => 'Sub', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root-a'], 'version' => '1'],
            ['id' => 'doc-a', 'name' => 'Plan', 'mimeType' => 'application/vnd.google-apps.document', 'parents' => ['sub-a'], 'headRevisionId' => '3'],
            ['id' => 'root-b', 'name' => 'Team B', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'doc-b', 'name' => 'Report', 'mimeType' => 'application/vnd.google-apps.document', 'parents' => ['root-b'], 'headRevisionId' => '1'],
            ['id' => 'file-1', 'name' => 'Offer.pdf', 'mimeType' => 'application/pdf', 'parents' => ['my-drive'], 'headRevisionId' => '1'],
            ['id' => 'gone-1', 'name' => 'Old', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
        ]]]);
        $this->driveReleasesService = new InMemoryAgentConnectionDriveReleasesService();
        $this->rootsChangedListener = new RecordingDriveRootsChangedListener();
        $this->driveReleasesService->setDriveRootsChangedListeners([$this->rootsChangedListener]);
        $this->agentConnection = $this->buildConnection();
        $agentConnectionsService = $this->driveReleasesService->inMemoryConnectionsService;
        $agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_A, self::SPACE_B];
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_OF_A_ACCOUNT_ID] = [self::SPACE_A];
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_OF_B_ACCOUNT_ID] = [self::SPACE_B];
        // the connection is released to both spaces, without roots of a release: each space uses every root
        $this->addConnectionRelease(self::SPACE_A);
        $this->addConnectionRelease(self::SPACE_B);
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_FILES;
        $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_READ;
        $agentConnectionsService->permissions->add($agentConnectionPermission);
    }

    public function testTheKindOfARootIsKeptFromTheProvidersFactsWhenItIsAttached(): void
    {
        self::assertSame(AgentConnectionDriveRoot::KIND_SHARED_DRIVE, $this->attachRoot('drive-1')->rootKind, 'the root item of a shared drive carries its own drive id');
        self::assertSame(AgentConnectionDriveRoot::KIND_FOLDER, $this->attachRoot('root-a')->rootKind);
        self::assertSame(AgentConnectionDriveRoot::KIND_FILE, AgentConnectionDriveRoot::kindOfDriveItem((new FakeAgentConnectionAdapter())->getDriveItem('file-1')));
        self::assertStringContainsString('SHARED_DRIVE', (string)$this->driveReleasesService->recordingActionsService->recordedActions[0]->outcomeText);
        $subFolderOfASharedDrive = (new FakeAgentConnectionAdapter())->getDriveItem('root-a');
        $subFolderOfASharedDrive->driveId = 'drive-1';
        self::assertSame(AgentConnectionDriveRoot::KIND_FOLDER, AgentConnectionDriveRoot::kindOfDriveItem($subFolderOfASharedDrive), 'a folder inside a shared drive is a folder');
    }

    public function testOnlyAFolderOrASharedDriveIsAttachedAsARoot(): void
    {
        $recordedActionCount = count($this->driveReleasesService->recordingActionsService->recordedActions);
        try {
            $this->attachRoot('file-1');
            self::fail('a single file is never a root');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('"Offer.pdf" is a file', $refused->getMessage());
        }
        self::assertSame(0, $this->driveReleasesService->findRootsOfConnection($this->agentConnection, true)->count(), 'nothing is stored');
        self::assertCount($recordedActionCount, $this->driveReleasesService->recordingActionsService->recordedActions, 'nothing is recorded');
        self::assertSame(AgentConnectionDriveRoot::KIND_SHARED_DRIVE, $this->attachRoot('drive-1')->rootKind);
        self::assertSame(AgentConnectionDriveRoot::KIND_FOLDER, $this->attachRoot('sub-a')->rootKind);
    }

    public function testARootStoredWithoutAKindGetsItWhenAPersonListsTheRoots(): void
    {
        $agentConnectionDriveRoot = $this->attachRoot('root-a');
        $agentConnectionDriveRoot->rootKind = AgentConnectionDriveRoot::KIND_UNKNOWN;
        $unreadableRoot = $this->attachRoot('gone-1');
        $unreadableRoot->rootKind = AgentConnectionDriveRoot::KIND_UNKNOWN;
        $unreadableRoot->itemId = 'not-at-the-provider';
        $listedRoots = $this->driveReleasesService->findRootsOfConnection($this->agentConnection, true);
        self::assertSame(1, $this->driveReleasesService->resolveUnknownRootKinds($this->agentConnection, $listedRoots, false));
        self::assertSame(AgentConnectionDriveRoot::KIND_FOLDER, $agentConnectionDriveRoot->rootKind, 'the answer of a read carries the kind');
        self::assertSame(0, $this->driveReleasesService->rootColumnWrites, 'a request that reads stores nothing');
        self::assertSame(AgentConnectionDriveRoot::KIND_UNKNOWN, $unreadableRoot->rootKind, 'a root the provider does not answer for keeps UNKNOWN');
        $agentConnectionDriveRoot->rootKind = AgentConnectionDriveRoot::KIND_UNKNOWN;
        self::assertSame(1, $this->driveReleasesService->resolveUnknownRootKinds($this->agentConnection, $listedRoots, true));
        self::assertSame(1, $this->driveReleasesService->rootColumnWrites, 'a request that writes stores the kind');
        self::assertSame(0, $this->driveReleasesService->resolveUnknownRootKinds($this->agentConnection, $listedRoots, true), 'a stored kind is not asked again');
    }

    public function testARevokedRootStaysStoredWithWhoAndWhenListedForThePersonAndInvisibleToEveryReaderOfTheAgent(): void
    {
        $this->attachRoot('root-a');
        $this->attachRoot('root-b');
        $this->driveReleasesService->removeRoot($this->agentConnection, 'root-a', self::OWNER_ACCOUNT_ID);

        $revokedRoot = $this->driveReleasesService->findRoot($this->agentConnection, 'root-a');
        self::assertSame(AgentConnectionDriveRoot::STATUS_REVOKED, $revokedRoot?->status);
        self::assertSame(self::OWNER_ACCOUNT_ID, $revokedRoot->revokedByAccountId);
        self::assertNotNull($revokedRoot->revokedAt);
        self::assertSame(['root-a', 'root-b'], $this->itemIdsOf(true), 'the management view lists the revoked root');
        self::assertSame(['root-b'], $this->itemIdsOf(false), 'the default read (the drive spaces of a connection) never returns it');
        self::assertSame(['root-b'], $this->agentConnection->getScopeBoundaryValues('FOLDER'), 'no folder line: no space, no mount, no tool reaches it');
        foreach ([AgentConnectionAccess::asOwner(), $this->accessInSpace(self::MEMBER_OF_A_ACCOUNT_ID, self::SPACE_A)] as $agentConnectionAccess) {
            self::assertSame(['root-b'], $this->getDriveScopeService()->findRootIds($this->agentConnection, $agentConnectionAccess));
            self::assertFalse($this->isReachable('doc-a', $agentConnectionAccess), 'the document tools refuse an item below the revoked root');
            self::assertTrue($this->isReachable('doc-b', $agentConnectionAccess));
        }
        self::assertSame('root-b', end($this->rootsChangedListener->folderLinesPerCall), 'the listener of changed roots fired with the roots that are left');
        self::assertCount(3, $this->rootsChangedListener->folderLinesPerCall, 'two attached, one revoked: three announcements');
    }

    public function testAttachingARevokedRootAgainUsesItsRowAndClearsWhoRevokedIt(): void
    {
        $firstRoot = $this->attachRoot('root-a');
        $this->driveReleasesService->removeRoot($this->agentConnection, 'root-a', self::OWNER_ACCOUNT_ID);
        $attachedAgain = $this->attachRoot('root-a');
        self::assertSame($firstRoot->id, $attachedAgain->id);
        self::assertSame(AgentConnectionDriveRoot::STATUS_ACTIVE, $attachedAgain->status);
        self::assertNull($attachedAgain->revokedAt);
        self::assertNull($attachedAgain->revokedByAccountId);
        self::assertSame(['root-a'], $this->agentConnection->getScopeBoundaryValues('FOLDER'));
        self::assertCount(1, $this->driveReleasesService->storedRoots);
    }

    public function testARootTheProviderNoLongerHasIsMarkedLostWithoutAPersonAndUsedByNobody(): void
    {
        $this->attachRoot('root-a');
        $this->attachRoot('gone-1');
        self::assertSame(0, $this->driveReleasesService->markLostRoots($this->agentConnection), 'both roots are there');
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'root-a', 'name' => 'Team A', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'gone-1', 'name' => 'Old', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1', 'trashed' => true],
        ]]]);
        self::assertSame(1, $this->driveReleasesService->markLostRoots($this->agentConnection));
        $lostRoot = $this->driveReleasesService->findRoot($this->agentConnection, 'gone-1');
        self::assertSame(AgentConnectionDriveRoot::STATUS_LOST, $lostRoot?->status);
        self::assertNull($lostRoot->revokedByAccountId, 'nobody revoked it');
        self::assertNotNull($lostRoot->revokedAt, 'when it was noticed');
        self::assertSame(['root-a'], $this->itemIdsOf(false));
        self::assertSame(['root-a', 'gone-1'], $this->itemIdsOf(true));
        self::assertSame(['root-a'], $this->agentConnection->getScopeBoundaryValues('FOLDER'));
        self::assertSame('root-a', end($this->rootsChangedListener->folderLinesPerCall));
        self::assertSame(0, $this->driveReleasesService->markLostRoots($this->agentConnection), 'a lost root is not asked again');
    }

    public function testASharedDriveStoredWithTheGenericNameGetsItsOwnNameAtTheNextReadAndCheck(): void
    {
        $sharedDriveRoot = $this->attachRoot('drive-1');
        $sharedDriveRoot->itemName = AgentConnectionDriveRoot::GENERIC_SHARED_DRIVE_NAME;
        $this->attachRoot('root-a');
        $listedRoots = $this->driveReleasesService->findRootsOfConnection($this->agentConnection, true);
        $announcementsBefore = count($this->rootsChangedListener->folderLinesPerCall);

        self::assertSame(1, $this->driveReleasesService->resolveUnknownRootKinds($this->agentConnection, $listedRoots, false), 'only the generic name is read again');
        self::assertSame('Marketing', $sharedDriveRoot->itemName, 'the answer of a read carries the drive\'s name');
        self::assertSame(0, $this->driveReleasesService->rootColumnWrites, 'a request that reads stores nothing');

        $sharedDriveRoot->itemName = AgentConnectionDriveRoot::GENERIC_SHARED_DRIVE_NAME;
        self::assertSame(1, $this->driveReleasesService->resolveUnknownRootKinds($this->agentConnection, $listedRoots, true));
        self::assertSame('Marketing', $sharedDriveRoot->itemName);
        self::assertCount($announcementsBefore + 1, $this->rootsChangedListener->folderLinesPerCall, 'the listeners rebuild what shows the name (the drive spaces)');
        self::assertSame(0, $this->driveReleasesService->resolveUnknownRootKinds($this->agentConnection, $listedRoots, true), 'a corrected name is not asked again');

        // renamed at the provider: the check takes the new name
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'drive-1', 'name' => 'Marketing', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => 'drive-1', 'version' => '2'],
            ['id' => 'root-a', 'name' => 'Team A', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
        ]]]);
        self::assertSame(0, $this->driveReleasesService->markLostRoots($this->agentConnection));
        self::assertSame('Marketing', $this->driveReleasesService->findRoot($this->agentConnection, 'drive-1')?->itemName);
        self::assertSame('Team A', $this->driveReleasesService->findRoot($this->agentConnection, 'root-a')?->itemName, 'an unchanged name stays');
        self::assertStringContainsString('root names read at the provider: drive-1', (string)end($this->driveReleasesService->recordingActionsService->recordedActions)->outcomeText);
    }

    public function testARefusalThatIsNoNotFoundLosesNoRoot(): void
    {
        $this->attachRoot('root-a');
        // the fake no longer knows the item and answers without a status: that may be an outage, the root stays
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => []]]);
        self::assertSame(0, $this->driveReleasesService->markLostRoots($this->agentConnection));
        self::assertSame(AgentConnectionDriveRoot::STATUS_ACTIVE, $this->driveReleasesService->findRoot($this->agentConnection, 'root-a')?->status);
        $this->agentConnection->status = AgentConnection::STATUS_EXPIRED;
        self::assertSame(0, $this->driveReleasesService->markLostRoots($this->agentConnection), 'a connection that is not usable is not asked');
    }

    public function testWithoutReleasesOfRootsEverySpaceOfTheConnectionUsesEveryRootAndTheFingerprintIsTheOneOfBefore(): void
    {
        $this->attachRoot('root-a');
        $this->attachRoot('root-b');
        self::assertSame(2, $this->driveReleasesService->scopeBoundaryWrites);
        self::assertSame("FOLDER:root-a\nFOLDER:root-b", $this->agentConnection->scopeBoundaries->fingerprintText(), 'the lines of a root without releases are the folder lines of before');
        foreach ([[self::MEMBER_OF_A_ACCOUNT_ID, self::SPACE_A], [self::MEMBER_OF_B_ACCOUNT_ID, self::SPACE_B]] as [$accountId, $agentSpaceId]) {
            $agentConnectionAccess = $this->accessInSpace($accountId, $agentSpaceId);
            self::assertSame(['root-a', 'root-b'], $agentConnectionAccess->getAllowedBoundaryValues($this->agentConnection, 'FOLDER'));
            self::assertSame([], $agentConnectionAccess->getWithheldDriveRootItemIds($this->agentConnection));
            $fingerprintOfBefore = hash('sha256', implode('|', [
                $this->agentConnection->id, "FOLDER:root-a\nFOLDER:root-b", AgentConnectionAccess::KIND_RELEASE,
                $agentConnectionAccess->agentConnectionRelease->id, null, $agentConnectionAccess->agentConnectionRelease->capabilityCeilings->fingerprintText(),
            ]));
            self::assertSame($fingerprintOfBefore, $agentConnectionAccess->fingerprint($this->agentConnection), 'no cache key of existing data changes');
        }
        self::assertSame([], $this->driveReleasesService->storedRootReleases);
    }

    public function testARootRestrictedToSpaceAIsNotReachedInSpaceBThroughTheReachOfAnExternalSpace(): void
    {
        $rootA = $this->attachRoot('root-a');
        $this->attachRoot('root-b');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        self::assertTrue($rootA->isRestrictedToAgentSpaces());

        // a tool call or mount of a conversation in the space (the reach an external space is checked with)
        self::assertSame(['root-a', 'root-b'], $this->allowedRootIdsOf(self::MEMBER_OF_A_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_A)));
        self::assertSame(['root-b'], $this->allowedRootIdsOf(self::MEMBER_OF_B_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_B)), 'space B lost the root restricted to space A');

        // a person in the file manager: the reach for one root across the spaces the account is a member of
        self::assertSame(['root-a', 'root-b'], $this->allowedRootIdsOf(self::MEMBER_OF_A_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-a')));
        self::assertNull($this->allowedRootIdsOf(self::MEMBER_OF_B_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-a')), 'a member of B only does not reach the root of A at all');
        self::assertSame(['root-b'], $this->allowedRootIdsOf(self::MEMBER_OF_B_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-b')));
        self::assertSame(['root-b'], $this->allowedRootIdsOf(self::MEMBER_OF_B_ACCOUNT_ID, AgentConnectionReach::acrossMemberSpaces()));

        // the owner keeps every root of the own connection
        self::assertSame(['root-a', 'root-b'], $this->allowedRootIdsOf(self::OWNER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-a')));
        self::assertSame(['root-a', 'root-b'], $this->allowedRootIdsOf(self::OWNER_ACCOUNT_ID, AgentConnectionReach::inSpace(null)));
    }

    public function testTheGateOfTheDocumentToolsRefusesAnItemBelowARestrictedRootInSpaceBAndAllowsItInSpaceA(): void
    {
        $rootA = $this->attachRoot('root-a');
        $this->attachRoot('root-b');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $accessInA = $this->accessInSpace(self::MEMBER_OF_A_ACCOUNT_ID, self::SPACE_A);
        $accessInB = $this->accessInSpace(self::MEMBER_OF_B_ACCOUNT_ID, self::SPACE_B);
        self::assertSame('doc-a', $this->runDocumentRead('doc-a', $accessInA)->itemId, 'a read of a document below the root in space A');
        self::assertSame('doc-b', $this->runDocumentRead('doc-b', $accessInB)->itemId, 'space B still reads below the roots it kept');
        self::assertSame(['root-b', 'doc-b'], array_map(static fn($driveItem): string => $driveItem->itemId, $this->getDriveScopeService()->searchInsideRoots(new FakeAgentConnectionAdapter(), $this->agentConnection, $accessInB, '', 10)->getElements()), 'a search in space B drops the hits below the root of A');
        try {
            $this->runDocumentRead('doc-a', $accessInB);
            self::fail('space B must not read below the root restricted to space A');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('outside the folders released', $refused->getMessage());
        }
        try {
            $this->runDocumentRead('root-a', $accessInB);
            self::fail('the root itself is refused as well');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('outside the folders released', $refused->getMessage());
        }
    }

    public function testAReleaseAndItsRevokeChangeTheFingerprintOfTheReachSoNoCachedAnswerSurvives(): void
    {
        $rootA = $this->attachRoot('root-a');
        $fingerprintInBBefore = $this->accessInSpace(self::MEMBER_OF_B_ACCOUNT_ID, self::SPACE_B)->fingerprint($this->agentConnection);
        $agentConnectionDriveRootRelease = $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $fingerprintInBRestricted = $this->accessInSpace(self::MEMBER_OF_B_ACCOUNT_ID, self::SPACE_B)->fingerprint($this->agentConnection);
        self::assertNotSame($fingerprintInBBefore, $fingerprintInBRestricted);
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_B, self::OWNER_ACCOUNT_ID);
        $fingerprintInBReleased = $this->accessInSpace(self::MEMBER_OF_B_ACCOUNT_ID, self::SPACE_B)->fingerprint($this->agentConnection);
        self::assertNotSame($fingerprintInBRestricted, $fingerprintInBReleased);
        self::assertTrue($this->isReachable('doc-a', $this->accessInSpace(self::MEMBER_OF_B_ACCOUNT_ID, self::SPACE_B)));
        $this->driveReleasesService->revokeRootRelease($this->agentConnection, $agentConnectionDriveRootRelease, self::OWNER_ACCOUNT_ID, false);
        self::assertNotSame($fingerprintInBReleased, $this->accessInSpace(self::MEMBER_OF_A_ACCOUNT_ID, self::SPACE_A)->fingerprint($this->agentConnection));
        self::assertFalse($this->isReachable('doc-a', $this->accessInSpace(self::MEMBER_OF_A_ACCOUNT_ID, self::SPACE_A)), 'the revoke bites at the next call of space A');
        self::assertTrue($this->isReachable('doc-a', $this->accessInSpace(self::MEMBER_OF_B_ACCOUNT_ID, self::SPACE_B)));
    }

    public function testRevokingTheLastReleaseLeavesTheRootToTheOwnerAndFollowingTheConnectionRestoresTheDefault(): void
    {
        $rootA = $this->attachRoot('root-a');
        $agentConnectionDriveRootRelease = $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        self::assertSame($agentConnectionDriveRootRelease, $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID), 'a second release to the same space answers the first');
        $this->driveReleasesService->revokeRootRelease($this->agentConnection, $agentConnectionDriveRootRelease, self::OWNER_ACCOUNT_ID, false);

        self::assertFalse($agentConnectionDriveRootRelease->isActive());
        self::assertSame(self::OWNER_ACCOUNT_ID, $agentConnectionDriveRootRelease->revokedByAccountId);
        self::assertTrue($rootA->isRestrictedToAgentSpaces(), 'the root does not fall back to every space of the connection');
        self::assertSame([], $this->allowedRootIdsOf(self::MEMBER_OF_A_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_A)));
        self::assertSame([], $this->allowedRootIdsOf(self::MEMBER_OF_B_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_B)));
        self::assertSame(['root-a'], $this->allowedRootIdsOf(self::OWNER_ACCOUNT_ID, AgentConnectionReach::inSpace(null)), 'the owner alone');
        self::assertCount(1, $this->driveReleasesService->findRootReleasesOfConnection($this->agentConnection, true)->getElements(), 'the revoked row stays');
        self::assertCount(0, $this->driveReleasesService->findRootReleasesOfConnection($this->agentConnection)->getElements());

        $this->driveReleasesService->followConnectionSharing($this->agentConnection, $rootA, self::OWNER_ACCOUNT_ID);
        self::assertFalse($rootA->isRestrictedToAgentSpaces());
        self::assertSame('FOLDER:root-a', $this->agentConnection->scopeBoundaries->fingerprintText(), 'only the folder line is left');
        self::assertSame(['root-a'], $this->allowedRootIdsOf(self::MEMBER_OF_B_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_B)));
    }

    public function testARootIsRestrictedWithoutNamingASpace(): void
    {
        $rootA = $this->attachRoot('root-a');
        $this->driveReleasesService->restrictRootToAgentSpaces($this->agentConnection, $rootA, self::OWNER_ACCOUNT_ID);
        self::assertTrue($this->agentConnection->scopeBoundaries->isDriveRootRestrictedToAgentSpaces('root-a'));
        self::assertSame("FOLDER:root-a\nFOLDER_AGENT_SPACE:root-a", $this->agentConnection->scopeBoundaries->fingerprintText());
        self::assertSame([], $this->allowedRootIdsOf(self::MEMBER_OF_A_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_A)));
        self::assertFalse($this->agentConnection->scopeBoundaries->hasUnreadableBoundary());
    }

    public function testOnlyTheReleasingPersonOrAManagerOfSystemConnectionsTakesAReleaseOfARootBack(): void
    {
        $rootA = $this->attachRoot('root-a');
        $agentConnectionDriveRootRelease = $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        try {
            $this->driveReleasesService->revokeRootRelease($this->agentConnection, $agentConnectionDriveRootRelease, self::MEMBER_OF_A_ACCOUNT_ID, false);
            self::fail('another account without the system right must be refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('Only the person who released it', $refused->getMessage());
        }
        self::assertTrue($agentConnectionDriveRootRelease->isActive());
        $this->driveReleasesService->revokeRootRelease($this->agentConnection, $agentConnectionDriveRootRelease, self::MEMBER_OF_A_ACCOUNT_ID, true);
        self::assertSame(self::MEMBER_OF_A_ACCOUNT_ID, $agentConnectionDriveRootRelease->revokedByAccountId, 'a manager of system connections may');
    }

    public function testAReleaseIsRefusedForASpaceTheHostDoesNotOfferForAnotherAccountAndForARootThatEnded(): void
    {
        $rootA = $this->attachRoot('root-a');
        foreach ([[99, self::OWNER_ACCOUNT_ID, 'not offered'], [self::SPACE_A, self::MEMBER_OF_A_ACCOUNT_ID, 'not the owner'], [0, self::OWNER_ACCOUNT_ID, 'no space']] as [$agentSpaceId, $accountId, $case]) {
            try {
                $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, $agentSpaceId, $accountId);
                self::fail($case);
            } catch (AgentConnectionRefusedException $refused) {
                self::assertStringContainsString('Publishing into this space is not allowed', $refused->getMessage(), $case);
            }
        }
        $this->driveReleasesService->removeRoot($this->agentConnection, 'root-a', self::OWNER_ACCOUNT_ID);
        $this->expectException(AgentConnectionRefusedException::class);
        $this->expectExceptionMessage('Only an active root');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
    }

    public function testEndingARestrictedRootRevokesItsReleasesAndAttachedAgainItStaysRestrictedToNoSpace(): void
    {
        $rootA = $this->attachRoot('root-a');
        $agentConnectionDriveRootRelease = $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $this->driveReleasesService->removeRoot($this->agentConnection, 'root-a', self::OWNER_ACCOUNT_ID);
        self::assertFalse($agentConnectionDriveRootRelease->isActive(), 'the release ends with its root');
        self::assertSame('', $this->agentConnection->scopeBoundaries->fingerprintText(), 'no line of the root is left');
        $attachedAgain = $this->attachRoot('root-a');
        self::assertTrue($attachedAgain->isRestrictedToAgentSpaces());
        self::assertSame([], $this->allowedRootIdsOf(self::MEMBER_OF_A_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_A)), 'attached again it is not silently open to every space');
        self::assertSame(['root-a'], $this->allowedRootIdsOf(self::OWNER_ACCOUNT_ID, AgentConnectionReach::inSpace(null)));
    }

    public function testBoundariesOfARequestNeverAddOrDropTheLinesOfARootsAgentSpaces(): void
    {
        $rootA = $this->attachRoot('root-a');
        $this->driveReleasesService->releaseRootToAgentSpace($this->agentConnection, $rootA, self::SPACE_A, self::OWNER_ACCOUNT_ID);
        $storedBoundaries = $this->agentConnection->scopeBoundaries;
        $forgedLine = AgentConnectionScopeBoundary::ofDriveRootInAgentSpace('root-a', self::SPACE_B);
        $requestBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(AgentConnectionScopeBoundary::of('FOLDER', 'root-a'), AgentConnectionScopeBoundary::of('LABEL', 'Team'), $forgedLine);
        self::assertSame("FOLDER:root-a\nLABEL:Team", $requestBoundaries->normalized()->fingerprintText(), 'a request cannot set a line of an agent space');
        $writtenBoundaries = $requestBoundaries->normalized()->withSystemBoundariesOf($storedBoundaries);
        self::assertSame("FOLDER:root-a\nFOLDER_AGENT_SPACE:root-a\nFOLDER_AGENT_SPACE:root-a@13\nLABEL:Team", $writtenBoundaries->fingerprintText(), 'the stored lines of the root stay');
        self::assertSame(['root-a'], $writtenBoundaries->getDriveRootIdsWithheldFromAgentSpace(self::SPACE_B));
        self::assertSame([], $writtenBoundaries->getDriveRootIdsWithheldFromAgentSpace(self::SPACE_A));
        self::assertSame(['root-a'], $writtenBoundaries->getDriveRootIdsWithheldFromAgentSpace(null));
    }

    public function testAFolderIsReleasedToTheAgentOnlyWithTheRightToShareAndASharedDriveIsDecidedByTheProvider(): void
    {
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'drive-1', 'name' => 'Marketing', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => 'drive-1', 'version' => '1', 'capabilities' => ['canShare' => false]],
            ['id' => 'shareable', 'name' => 'Offers', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1', 'capabilities' => ['canShare' => true]],
            ['id' => 'read-only', 'name' => 'Foreign', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['drive-1'], 'driveId' => 'drive-1', 'version' => '1', 'capabilities' => ['canShare' => false]],
        ]]]);
        $agentIdentityConnection = AgentConnection::newInstance();
        $agentIdentityConnection->id = 42;
        $agentIdentityConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentIdentityConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $agentIdentityConnection->externalAddress = 'agent@example.org';
        $agentIdentityConnection->agentSpaceId = self::SPACE_A;
        $agentIdentityConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->driveReleasesService->inMemoryConnectionsService->accountIdsPublishingIntoSystemSpaces = [self::OWNER_ACCOUNT_ID];

        $folderRoot = $this->driveReleasesService->releaseToAgent($this->agentConnection, 'shareable', $agentIdentityConnection, 'reader', self::OWNER_ACCOUNT_ID);
        self::assertSame(AgentConnectionDriveRoot::WAY_RELEASED_TO_AGENT, $folderRoot->releaseWay);
        self::assertSame(AgentConnectionDriveRoot::KIND_FOLDER, $folderRoot->rootKind);
        // the read of a shared drive's root item carries no capability of the drive: the share itself is the check
        $sharedDriveRoot = $this->driveReleasesService->releaseToAgent($this->agentConnection, 'drive-1', $agentIdentityConnection, 'reader', self::OWNER_ACCOUNT_ID);
        self::assertSame(AgentConnectionDriveRoot::KIND_SHARED_DRIVE, $sharedDriveRoot->rootKind);
        self::assertSame(AgentConnectionDriveRoot::STATUS_ACTIVE, $sharedDriveRoot->status);
        self::assertSame(['shareable', 'drive-1'], $agentIdentityConnection->getScopeBoundaryValues('FOLDER'));
        $this->expectException(AgentConnectionRefusedException::class);
        $this->expectExceptionMessage('it needs the right to share');
        $this->driveReleasesService->releaseToAgent($this->agentConnection, 'read-only', $agentIdentityConnection, 'reader', self::OWNER_ACCOUNT_ID);
    }

    protected function attachRoot(string $itemId): AgentConnectionDriveRoot
    {
        return $this->driveReleasesService->addRoot($this->agentConnection, $itemId, self::OWNER_ACCOUNT_ID, AgentConnectionDriveRoot::WAY_PERSON_ROOT);
    }

    /** @return string[] */
    protected function itemIdsOf(bool $withRevoked): array
    {
        $itemIds = [];
        foreach ($this->driveReleasesService->findRootsOfConnection($this->agentConnection, $withRevoked)->getElements() as $agentConnectionDriveRoot) {
            $itemIds[] = (string)$agentConnectionDriveRoot->itemId;
        }
        return $itemIds;
    }

    protected function accessInSpace(int $accountId, int $agentSpaceId): AgentConnectionAccess
    {
        $agentConnectionAccess = $this->driveReleasesService->inMemoryConnectionsService->getAccessOfAccount($this->agentConnection, $accountId, AgentConnectionReach::inSpace($agentSpaceId), AgentConnectionPermission::CAPABILITY_FILES);
        self::assertNotNull($agentConnectionAccess);
        return $agentConnectionAccess;
    }

    /**
     * The roots of the FILES reach, read the way an external drive space is checked: the access of the account in
     * that reach, then its folder values; null when the account does not reach the connection there.
     *
     * @return string[]|null
     */
    protected function allowedRootIdsOf(int $accountId, AgentConnectionReach $agentConnectionReach): ?array
    {
        $agentConnectionsService = $this->driveReleasesService->inMemoryConnectionsService;
        $agentConnectionAccess = $agentConnectionsService->getAccessOfAccount($this->agentConnection, $accountId, $agentConnectionReach, AgentConnectionPermission::CAPABILITY_FILES);
        if ($agentConnectionAccess === null
            || $agentConnectionsService->getEffectiveLevel($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, $accountId, $agentConnectionReach) === AgentConnectionPermission::LEVEL_OFF) {
            return null;
        }
        return $agentConnectionAccess->getAllowedBoundaryValues($this->agentConnection, AgentConnectionDriveScopeService::BOUNDARY_KIND_FOLDER) ?? [];
    }

    /** The deferred call every drive tool runs behind the gate: the item must lie inside the roots of the reach */
    protected function runDocumentRead(string $itemId, AgentConnectionAccess $agentConnectionAccess): mixed
    {
        $fakeAdapter = new FakeAgentConnectionAdapter();
        $rootedDriveCall = new AgentConnectionRootedDriveCall($this->getDriveScopeService(), $fakeAdapter, $this->agentConnection, $agentConnectionAccess, $itemId, $fakeAdapter, 'getDriveItem', [$itemId]);
        return $rootedDriveCall();
    }

    protected function isReachable(string $itemId, AgentConnectionAccess $agentConnectionAccess): bool
    {
        try {
            $this->runDocumentRead($itemId, $agentConnectionAccess);
            return true;
        } catch (AgentConnectionRefusedException) {
            return false;
        }
    }

    protected function getDriveScopeService(): AgentConnectionDriveScopeService
    {
        /** @var AgentConnectionDriveScopeService $agentConnectionDriveScopeService */
        $agentConnectionDriveScopeService = DDDService::instance()->getService(AgentConnectionDriveScopeService::class);
        return $agentConnectionDriveScopeService;
    }

    protected function buildConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 41;
        $agentConnection->displayName = 'Team drive';
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        return $agentConnection;
    }

    protected function addConnectionRelease(int $agentSpaceId): void
    {
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->id = $agentSpaceId * 10;
        $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_AGENT_SPACE;
        $agentConnectionRelease->agentSpaceId = $agentSpaceId;
        $agentConnectionRelease->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $this->driveReleasesService->inMemoryConnectionsService->releases->add($agentConnectionRelease);
    }
}
