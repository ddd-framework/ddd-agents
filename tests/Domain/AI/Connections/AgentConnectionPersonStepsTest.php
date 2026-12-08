<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionProviderCall;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionPlaceReadOnlyException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Tests\Agents\Support\Connections\PersonStepAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A person's request in a management screen: the access is chosen per released drive root (level and roots of the
 * same release, no release disappears), and a person's write runs through the gate without a consent step and outside
 * the agent's send limits, audited under its `person.*` name. A tool call never runs that way. The FILES level of a
 * place applies to a person too: READ refuses a person's write with 403, WRITE_WITH_APPROVAL and SEND_BY_RULE let it
 * through without a consent step, no level inherits, and before the column exists nothing changes.
 */
class AgentConnectionPersonStepsTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 1;
    protected const int MEMBER_ACCOUNT_ID = 5;
    protected const int STRANGER_ACCOUNT_ID = 6;

    protected PersonStepAgentConnectionOperationsService $operationsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'root-a', 'name' => 'Team A', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'sub-a', 'name' => 'Sub', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root-a'], 'version' => '1'],
            ['id' => 'file-a', 'name' => 'Notes.txt', 'mimeType' => 'text/plain', 'parents' => ['sub-a'], 'headRevisionId' => '3', 'content' => 'old'],
            ['id' => 'root-b', 'name' => 'Team B', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'file-b', 'name' => 'Report.txt', 'mimeType' => 'text/plain', 'parents' => ['root-b'], 'headRevisionId' => '1', 'content' => 'b'],
        ]]]);
        $this->operationsService = new PersonStepAgentConnectionOperationsService();
        $this->agentConnection = $this->buildConnection('root-a', 'root-b');
        $agentConnectionsService = $this->operationsService->inMemoryConnectionsService;
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [13, 14];
        // two releases of ONE connection: space 13 writes below root-a, space 14 only reads below root-b
        $this->addRelease(13, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, 'root-a');
        $this->addRelease(14, AgentConnectionPermission::LEVEL_READ, 'root-b');
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_FILES;
        $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL;
        $agentConnectionsService->permissions->add($agentConnectionPermission);
    }

    public function testAPersonsReachIsEveryMemberSpaceAndACopyCarriesAnotherRoot(): void
    {
        $personReach = AgentConnectionReach::ofPerson('root-a');
        self::assertTrue($personReach->acrossMemberSpaces);
        self::assertSame('root-a', $personReach->driveRootItemId);
        self::assertNull(AgentConnectionReach::ofPerson()->driveRootItemId);
        $otherRootReach = $personReach->withDriveRoot('root-b');
        self::assertSame('root-b', $otherRootReach->driveRootItemId);
        self::assertTrue($otherRootReach->acrossMemberSpaces);
        self::assertSame('root-a', $personReach->driveRootItemId, 'a copy: the first reach keeps its root');
        self::assertNull(AgentConnectionReach::acrossMemberSpaces()->driveRootItemId, 'the management view of today names no root');
    }

    public function testEachRootGetsTheLevelAndTheRootsOfItsOwnRelease(): void
    {
        $agentConnectionsService = $this->operationsService->inMemoryConnectionsService;
        $filesCapability = AgentConnectionPermission::CAPABILITY_FILES;

        $accessOfRootA = $agentConnectionsService->getAccessOfAccount($this->agentConnection, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-a'), $filesCapability);
        self::assertSame(13, $accessOfRootA?->agentConnectionRelease?->agentSpaceId);
        self::assertSame(['root-a'], $accessOfRootA->getAllowedBoundaryValues($this->agentConnection, 'FOLDER'));
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $agentConnectionsService->getEffectiveLevel($this->agentConnection, $filesCapability, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-a')));

        $accessOfRootB = $agentConnectionsService->getAccessOfAccount($this->agentConnection, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-b'), $filesCapability);
        self::assertSame(14, $accessOfRootB?->agentConnectionRelease?->agentSpaceId, 'the second release does not disappear behind the one with the higher ceiling');
        self::assertSame(['root-b'], $accessOfRootB->getAllowedBoundaryValues($this->agentConnection, 'FOLDER'));
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $agentConnectionsService->getEffectiveLevel($this->agentConnection, $filesCapability, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-b')), 'the write level of the other release never reaches this root');

        self::assertNull($agentConnectionsService->getAccessOfAccount($this->agentConnection, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-of-neither'), $filesCapability), 'a root of neither release is refused');
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $agentConnectionsService->getEffectiveLevel($this->agentConnection, $filesCapability, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-of-neither')));
        self::assertNull($agentConnectionsService->getAccessOfAccount($this->agentConnection, self::STRANGER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-a'), $filesCapability), 'no member, no access');
    }

    public function testWithoutARootTheBestReleaseWinsAsBeforeAndTheOwnerBranchIsUnchanged(): void
    {
        $agentConnectionsService = $this->operationsService->inMemoryConnectionsService;
        $filesCapability = AgentConnectionPermission::CAPABILITY_FILES;
        self::assertSame(13, $agentConnectionsService->getAccessOfAccount($this->agentConnection, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::ofPerson(), $filesCapability)?->agentConnectionRelease?->agentSpaceId);
        self::assertSame(13, $agentConnectionsService->getAccessOfAccount($this->agentConnection, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::acrossMemberSpaces(), $filesCapability)?->agentConnectionRelease?->agentSpaceId);
        self::assertSame(14, $agentConnectionsService->getAccessOfAccount($this->agentConnection, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(14), $filesCapability)?->agentConnectionRelease?->agentSpaceId, 'a conversation of space 14 still reaches its own release');
        self::assertSame(AgentConnectionAccess::KIND_OWNER, $agentConnectionsService->getAccessOfAccount($this->agentConnection, self::OWNER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-of-neither'), $filesCapability)?->kind);
    }

    public function testAReleaseAndAConnectionWithoutRootsHoldNoRoot(): void
    {
        $agentConnectionsService = $this->operationsService->inMemoryConnectionsService;
        $connectionWithoutRoots = $this->buildConnection();
        self::assertNull($agentConnectionsService->getAccessOfAccount($connectionWithoutRoots, self::STRANGER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-a'), AgentConnectionPermission::CAPABILITY_FILES));
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::STRANGER_ACCOUNT_ID] = [15];
        $this->addRelease(15, AgentConnectionPermission::LEVEL_SEND_BY_RULE);
        self::assertNull($agentConnectionsService->getAccessOfAccount($connectionWithoutRoots, self::STRANGER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-a'), AgentConnectionPermission::CAPABILITY_FILES), 'no roots on either side: the release does not hold the root');
        self::assertSame(15, $agentConnectionsService->getAccessOfAccount($connectionWithoutRoots, self::STRANGER_ACCOUNT_ID, AgentConnectionReach::ofPerson(), AgentConnectionPermission::CAPABILITY_FILES)?->agentConnectionRelease?->agentSpaceId);
    }

    public function testAPersonOperationCarriesItsReachAndNoProvenance(): void
    {
        $personReach = AgentConnectionReach::ofPerson('root-a');
        $agentConnectionOperation = AgentConnectionOperation::createForPerson($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createFolder', self::MEMBER_ACCOUNT_ID, $personReach);
        self::assertSame('person.createFolder', $agentConnectionOperation->toolName);
        self::assertNull($agentConnectionOperation->callProvenance);
        self::assertSame($personReach, $agentConnectionOperation->getReach());
        self::assertNull($agentConnectionOperation->getConversationId());
        self::assertTrue($agentConnectionOperation->isPersonStep());

        $toolOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createFolder', self::MEMBER_ACCOUNT_ID, null);
        self::assertFalse($toolOperation->isPersonStep());
        self::assertFalse($toolOperation->getReach()->acrossMemberSpaces, 'without an own reach an operation without a call still reaches only its space');
        $callProvenance = new AgentToolCallProvenance(conversationId: 600);
        $callProvenance->agentSpaceId = 13;
        $callOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createFolder', self::MEMBER_ACCOUNT_ID, $callProvenance);
        self::assertSame(13, $callOperation->getReach()->agentSpaceId);
        self::assertSame(600, $callOperation->getReach()->aIConversationId);
    }

    public function testAPersonsWriteRunsAtTheLevelOfItsRootAndIsAudited(): void
    {
        $sendResult = $this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Drafts'));
        self::assertSame('fake-new-1', $sendResult->externalId);
        self::assertSame('1', $sendResult->revisionId);
        $createdFolder = (new FakeAgentConnectionAdapter())->getDriveItem('fake-new-1');
        self::assertSame(['sub-a'], $createdFolder->parentIds);
        self::assertSame(AgentConnectionDriveItem::KIND_FOLDER, $createdFolder->kind);

        $auditRow = $this->operationsService->recordingActionsService->lastRecordedAction();
        self::assertSame(AgentConnectionAction::OUTCOME_DONE, $auditRow?->outcome);
        self::assertSame('person.createFolder', $auditRow->toolName);
        self::assertSame(self::MEMBER_ACCOUNT_ID, $auditRow->actingAccountId);
        self::assertSame(AgentConnectionAction::OPERATION_CREATE, $auditRow->operation);
        self::assertNull($auditRow->aiConversationId, 'a person\'s step belongs to no conversation');
        self::assertNull($auditRow->agentConnectionApprovalRequestId, 'no approval request: the click is the yes');
        self::assertSame(64, strlen((string)$auditRow->contentHash));
    }

    public function testALevelTooLowForTheRootRefusesAndIsAudited(): void
    {
        try {
            $this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-b', 'root-b', 'Drafts'));
            self::fail('space 14 only reads below root-b');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('only at level READ', $refused->getMessage());
        }
        $auditRow = $this->operationsService->recordingActionsService->lastRecordedAction();
        self::assertSame(AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $auditRow?->outcome);
        self::assertSame('person.createFolder', $auditRow->toolName);
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps(), 'nothing reached the provider');
    }

    public function testTheWriteLevelOfOneRootNeverWritesBelowTheOther(): void
    {
        // the reach names root-a (write level), the target lies below root-b: outside the roots of that release
        try {
            $this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'root-b', 'Drafts'));
            self::fail('the roots of the reach are those of its own release');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('lies outside the folders released', $refused->getMessage());
        }
        self::assertSame(AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $this->operationsService->recordingActionsService->lastRecordedAction()?->outcome);
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps());
    }

    public function testAToolCallNeverRunsAsAPersonsStep(): void
    {
        $callProvenance = new AgentToolCallProvenance(conversationId: 600);
        $callProvenance->agentSpaceId = 13;
        $withProvenance = $this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Drafts');
        $withProvenance->callProvenance = $callProvenance;
        $this->assertRefusedAsNoPersonStep($withProvenance, 'an operation with a call provenance');

        $toolOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createDriveFolder', self::MEMBER_ACCOUNT_ID, null);
        $toolOperation->stepArguments = $this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Drafts')->stepArguments;
        $this->assertRefusedAsNoPersonStep($toolOperation, 'an operation that was not created for a person');

        $toolOperation->reach = AgentConnectionReach::ofPerson('root-a');
        $this->assertRefusedAsNoPersonStep($toolOperation, 'a reach alone makes no person step: the name is missing');
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps());
    }

    public function testAPersonsStepsAreNeitherStoppedByNorAskedAgainstTheSendLimits(): void
    {
        $this->agentConnection->sendsPerHourLimit = 3;
        $this->agentConnection->sendsPerDayLimit = 5;
        $recordingActionsService = $this->operationsService->recordingActionsService;
        // the agent used up its limits: a person's step still runs
        $recordingActionsService->outwardDoneCount = 500;
        for ($stepNumber = 1; $stepNumber <= 25; $stepNumber++) {
            $this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Folder ' . $stepNumber));
        }
        self::assertSame(25, FakeAgentConnectionAdapter::countRecordedSteps(), 'more than the hourly limit of person steps ran');
        self::assertSame(0, $recordingActionsService->limitReads, 'the limits are not even read for a person');
        self::assertCount(25, $recordingActionsService->recordedActions);
        foreach ($recordingActionsService->recordedActions as $auditRow) {
            self::assertStringStartsWith(AgentConnectionOperation::PERSON_TOOL_NAME_PREFIX, (string)$auditRow->toolName, 'the prefix the limit count leaves out');
        }
    }

    public function testATrashNeedsTheDeleteLevelAndARootIsNeverTrashed(): void
    {
        $trashByMember = $this->buildItemStep(self::MEMBER_ACCOUNT_ID, 'root-a', AgentConnectionDriveStepsService::STEP_TRASH, AgentConnectionAction::OPERATION_DELETE, 'trash', 'file-a');
        try {
            $this->operationsService->runPersonStep($trashByMember);
            self::fail('the release of space 13 ends at the write level');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('this step needs DELETE_WITH_APPROVAL', $refused->getMessage());
        }
        $trashOfRootByOwner = $this->buildItemStep(self::OWNER_ACCOUNT_ID, 'root-a', AgentConnectionDriveStepsService::STEP_TRASH, AgentConnectionAction::OPERATION_DELETE, 'trash', 'root-a');
        try {
            $this->operationsService->runPersonStep($trashOfRootByOwner);
            self::fail('a released root is never trashed');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame(AgentConnectionDriveStepsService::ROOT_NOT_MOVED_OR_TRASHED, $refused->getMessage());
        }
        self::assertFalse((new FakeAgentConnectionAdapter())->getDriveItem('root-a')->isTrashed);
        $this->operationsService->runPersonStep($this->buildItemStep(self::OWNER_ACCOUNT_ID, 'root-a', AgentConnectionDriveStepsService::STEP_TRASH, AgentConnectionAction::OPERATION_DELETE, 'trash', 'file-a'));
        self::assertTrue((new FakeAgentConnectionAdapter())->getDriveItem('file-a')->isTrashed);
    }

    public function testAnUnusableConnectionRefusesAPersonsStep(): void
    {
        $this->agentConnection->status = AgentConnection::STATUS_PAUSED;
        $this->expectException(AgentConnectionRefusedException::class);
        $this->expectExceptionMessage('PAUSED');
        $this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Drafts'));
    }

    public function testAReadOfThePersonsScreenPassesTheGateWithoutAConversation(): void
    {
        $fakeAdapter = new FakeAgentConnectionAdapter();
        $readOperation = AgentConnectionOperation::createForPerson($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_READ, 'readItem', self::MEMBER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-b'));
        $this->operationsService->requireAudienceFits($readOperation);
        $driveItem = $this->operationsService->runRead($readOperation, AgentConnectionProviderCall::of($fakeAdapter, 'getDriveItem', 'file-b'));
        self::assertSame('file-b', $driveItem->itemId);
        $auditRow = $this->operationsService->recordingActionsService->lastRecordedAction();
        self::assertSame(AgentConnectionAction::OUTCOME_DONE, $auditRow?->outcome);
        self::assertSame('person.readItem', $auditRow->toolName);
        self::assertNull($auditRow->contentHash, 'a read stores no content hash');

        $strangerRead = AgentConnectionOperation::createForPerson($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_READ, 'readItem', self::STRANGER_ACCOUNT_ID, AgentConnectionReach::ofPerson('root-b'));
        $this->expectException(AgentConnectionRefusedException::class);
        $this->expectExceptionMessage('only at level OFF');
        $this->operationsService->runRead($strangerRead, AgentConnectionProviderCall::of($fakeAdapter, 'getDriveItem', 'file-b'));
    }

    public function testAReadOnlyPlaceRefusesAPersonsWriteWith403AndIsAudited(): void
    {
        $this->setPlaces(['root-a' => AgentConnectionPermission::LEVEL_READ]);
        try {
            $this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Drafts'));
            self::fail('the place root-a is set to read only');
        } catch (AgentConnectionPlaceReadOnlyException $placeReadOnly) {
            self::assertSame(403, $placeReadOnly->getCode());
            self::assertStringContainsString('The place "Team A" of the connection "Team drive" is set to read only', $placeReadOnly->getMessage());
            self::assertStringContainsString('Nothing was done.', $placeReadOnly->getMessage());
            self::assertSame(AgentConnectionPlaceReadOnlyException::REASON_CODE, $placeReadOnly->reasonCode);
            self::assertSame(1, $placeReadOnly->agentConnectionDriveRootId);
        }
        $auditRow = $this->operationsService->recordingActionsService->lastRecordedAction();
        self::assertSame(AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $auditRow?->outcome);
        self::assertSame('person.createFolder', $auditRow->toolName);
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps(), 'nothing reached the provider');
    }

    public function testTheRefusalReachesAScreenAs403JsonWithItsReasonCode(): void
    {
        $this->setPlaces(['root-a' => AgentConnectionPermission::LEVEL_READ]);
        try {
            $this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Drafts'));
            self::fail('the place root-a is set to read only');
        } catch (AgentConnectionPlaceReadOnlyException $placeReadOnly) {
            // the kernel's exception listener answers with the exception's code and its JSON
            self::assertSame(403, $placeReadOnly->getCode());
            $refusalJson = json_decode($placeReadOnly->toJSON(), true);
            self::assertSame('PLACE_READ_ONLY', $refusalJson['reasonCode'] ?? null);
            self::assertSame(1, $refusalJson['agentConnectionDriveRootId'] ?? null);
        }
    }

    public function testNestedPlacesTheStricterOneDecidesAPersonsWrite(): void
    {
        // root-a lies inside root-b: a write in sub-a touches both places
        $nestedChains = [
            'root-b' => ['root-b', 'my-drive'],
            'root-a' => ['root-a', 'root-b', 'my-drive'],
            'sub-a' => ['sub-a', 'root-a', 'root-b', 'my-drive'],
        ];
        foreach ([
            'outer read only' => [AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionPermission::LEVEL_READ],
            'inner read only' => [AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::LEVEL_SEND_BY_RULE],
        ] as $case => [$innerLevel, $outerLevel]) {
            $this->setPlaces(['root-a' => $innerLevel, 'root-b' => $outerLevel]);
            $this->operationsService->drivePlaceLevelsService->fixtureChainDriveScopeService->chainsByItemId = $nestedChains;
            try {
                $this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Drafts'));
                self::fail($case . ': the read-only place of the two wins');
            } catch (AgentConnectionPlaceReadOnlyException $placeReadOnly) {
                self::assertSame($innerLevel === AgentConnectionPermission::LEVEL_READ ? 1 : 2, $placeReadOnly->agentConnectionDriveRootId, $case);
            }
        }
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps(), 'nothing reached the provider');

        $this->setPlaces(['root-a' => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, 'root-b' => AgentConnectionPermission::LEVEL_SEND_BY_RULE]);
        $this->operationsService->drivePlaceLevelsService->fixtureChainDriveScopeService->chainsByItemId = $nestedChains;
        self::assertNotNull($this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Drafts'))->externalId);
    }

    public function testTheStricterPlaceOfItemAndTargetDecidesAPersonsMove(): void
    {
        // the item lies in a place with consent, the target in a read-only place: the move is refused (owner's reach)
        $this->setPlaces(['root-a' => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, 'root-b' => AgentConnectionPermission::LEVEL_READ]);
        $moveIntoReadOnlyPlace = $this->buildItemStep(self::OWNER_ACCOUNT_ID, 'root-a', AgentConnectionDriveStepsService::STEP_MOVE, AgentConnectionAction::OPERATION_UPDATE, 'move', 'file-a');
        $moveIntoReadOnlyPlace->stepArguments->parentFolderId = 'root-b';
        try {
            $this->operationsService->runPersonStep($moveIntoReadOnlyPlace);
            self::fail('a move into a read-only place is a write there, also for the connection\'s owner');
        } catch (AgentConnectionPlaceReadOnlyException $placeReadOnly) {
            self::assertStringContainsString('"Team B"', $placeReadOnly->getMessage());
        }
        self::assertSame(['sub-a'], (new FakeAgentConnectionAdapter())->getDriveItem('file-a')->parentIds, 'the file stayed where it was');
    }

    public function testAPlaceWithOrWithoutConsentAndAnInheritingPlaceLetAPersonsWriteThrough(): void
    {
        foreach ([AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_SEND_BY_RULE, null] as $stepNumber => $placeLevel) {
            $this->setPlaces(['root-a' => $placeLevel, 'root-b' => AgentConnectionPermission::LEVEL_READ]);
            $sendResult = $this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Folder ' . $stepNumber));
            self::assertNotNull($sendResult->externalId, ($placeLevel ?? 'null') . ': the person\'s click is the yes');
            $auditRow = $this->operationsService->recordingActionsService->lastRecordedAction();
            self::assertSame(AgentConnectionAction::OUTCOME_DONE, $auditRow?->outcome);
            self::assertNull($auditRow->agentConnectionApprovalRequestId, 'no approval request for a person');
        }
        self::assertSame(3, FakeAgentConnectionAdapter::countRecordedSteps());
    }

    public function testBeforeTheColumnExistsAPersonsWriteRunsAsBefore(): void
    {
        $this->setPlaces(['root-a' => AgentConnectionPermission::LEVEL_READ]);
        $this->operationsService->drivePlaceLevelsService->isColumnPresent = false;

        $sendResult = $this->operationsService->runPersonStep($this->buildCreateFolderStep(self::MEMBER_ACCOUNT_ID, 'root-a', 'sub-a', 'Drafts'));

        self::assertSame('fake-new-1', $sendResult->externalId);
        self::assertSame(AgentConnectionAction::OUTCOME_DONE, $this->operationsService->recordingActionsService->lastRecordedAction()?->outcome);
        self::assertSame([], $this->operationsService->drivePlaceLevelsService->fixtureChainDriveScopeService->askedItemIds, 'nothing is read at the provider');
    }

    public function testTheLevelAPersonWorksWithInAPlaceForAScreen(): void
    {
        $this->setPlaces(['root-a' => AgentConnectionPermission::LEVEL_SEND_BY_RULE, 'root-b' => AgentConnectionPermission::LEVEL_READ]);
        $drivePlaceLevelsService = $this->operationsService->drivePlaceLevelsService;
        $fakeAdapter = new FakeAgentConnectionAdapter();
        $writeLevel = AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL;

        self::assertSame(AgentConnectionPermission::LEVEL_READ, $drivePlaceLevelsService->findPersonFilesLevelOfItem($this->agentConnection, $fakeAdapter, 'root-b', $writeLevel), 'a read-only place: the screen hides the writes');
        self::assertSame($writeLevel, $drivePlaceLevelsService->findPersonFilesLevelOfItem($this->agentConnection, $fakeAdapter, 'sub-a', $writeLevel), 'without consent for the agent: the person keeps the own level');
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $drivePlaceLevelsService->findPersonFilesLevelOfItem($this->agentConnection, $fakeAdapter, 'root-b', AgentConnectionPermission::LEVEL_OFF), 'never above the person\'s level');
        $drivePlaceLevelsService->isColumnPresent = false;
        self::assertSame($writeLevel, $drivePlaceLevelsService->findPersonFilesLevelOfItem($this->agentConnection, $fakeAdapter, 'root-b', $writeLevel), 'before the column every place inherits');

        // the same rule for a client that holds the place's level itself
        self::assertSame(AgentConnectionPermission::LEVEL_READ, AgentConnectionDriveRoot::personCeilingOfPlaceFilesLevel(AgentConnectionPermission::LEVEL_READ));
        self::assertSame(AgentConnectionPermission::LEVEL_READ, AgentConnectionDriveRoot::personCeilingOfPlaceFilesLevel('SOMETHING_ELSE'), 'an unknown value fails closed');
        foreach ([null, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_SEND_BY_RULE] as $placeLevel) {
            self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionDriveRoot::personCeilingOfPlaceFilesLevel($placeLevel), ($placeLevel ?? 'null') . ' takes nothing from a person');
        }
    }

    /**
     * The two released roots as places of the fixture (root-a id 1, root-b id 2) with the given levels; the chains of
     * the seeded items as the FAKE drive holds them
     *
     * @param array<string, string|null> $levelsByRootItemId
     */
    protected function setPlaces(array $levelsByRootItemId): void
    {
        $drivePlaceLevelsService = $this->operationsService->drivePlaceLevelsService;
        $drivePlaceLevelsService->fixtureRoots = [];
        foreach (['root-a' => [1, 'Team A'], 'root-b' => [2, 'Team B']] as $rootItemId => [$rootId, $rootName]) {
            $agentConnectionDriveRoot = new AgentConnectionDriveRoot();
            $agentConnectionDriveRoot->id = $rootId;
            $agentConnectionDriveRoot->agentConnectionId = (int)$this->agentConnection->id;
            $agentConnectionDriveRoot->itemId = $rootItemId;
            $agentConnectionDriveRoot->itemName = $rootName;
            $agentConnectionDriveRoot->status = AgentConnectionDriveRoot::STATUS_ACTIVE;
            $agentConnectionDriveRoot->filesLevel = $levelsByRootItemId[$rootItemId] ?? null;
            $drivePlaceLevelsService->fixtureRoots[] = $agentConnectionDriveRoot;
        }
        $drivePlaceLevelsService->fixtureChainDriveScopeService->chainsByItemId = [
            'root-a' => ['root-a', 'my-drive'],
            'sub-a' => ['sub-a', 'root-a', 'my-drive'],
            'file-a' => ['file-a', 'sub-a', 'root-a', 'my-drive'],
            'root-b' => ['root-b', 'my-drive'],
            'file-b' => ['file-b', 'root-b', 'my-drive'],
        ];
    }

    protected function assertRefusedAsNoPersonStep(AgentConnectionOperation $agentConnectionOperation, string $case): void
    {
        try {
            $this->operationsService->runPersonStep($agentConnectionOperation);
            self::fail($case . ' must be refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('a tool call never does', $refused->getMessage(), $case);
            self::assertSame(AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $this->operationsService->recordingActionsService->lastRecordedAction()?->outcome, $case . ' is audited');
        }
    }

    protected function buildCreateFolderStep(int $actingAccountId, string $driveRootItemId, string $parentFolderId, string $folderName): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::createForPerson($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createFolder', $actingAccountId, AgentConnectionReach::ofPerson($driveRootItemId));
        $agentConnectionOperation->stepArguments = AgentConnectionStepArguments::forDriveStep(AgentConnectionDriveStepsService::STEP_CREATE_FOLDER);
        $agentConnectionOperation->stepArguments->parentFolderId = $parentFolderId;
        $agentConnectionOperation->stepArguments->fileName = $folderName;
        return $agentConnectionOperation;
    }

    protected function buildItemStep(int $actingAccountId, string $driveRootItemId, string $stepKind, string $operation, string $actionName, string $itemId): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::createForPerson($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, $operation, $actionName, $actingAccountId, AgentConnectionReach::ofPerson($driveRootItemId));
        $agentConnectionOperation->stepArguments = AgentConnectionStepArguments::forDriveStep($stepKind);
        $agentConnectionOperation->stepArguments->itemId = $itemId;
        return $agentConnectionOperation;
    }

    protected function buildConnection(string ...$rootItemIds): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 41;
        $agentConnection->displayName = 'Team drive';
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        if ($rootItemIds !== []) {
            $agentConnection->scopeBoundaries = $this->buildFolderBoundaries(...$rootItemIds);
        }
        return $agentConnection;
    }

    protected function addRelease(int $agentSpaceId, string $filesCeiling, string ...$rootItemIds): void
    {
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->id = $agentSpaceId * 10;
        $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_AGENT_SPACE;
        $agentConnectionRelease->agentSpaceId = $agentSpaceId;
        $agentConnectionRelease->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => $filesCeiling]);
        if ($rootItemIds !== []) {
            $agentConnectionRelease->scopeBoundaries = $this->buildFolderBoundaries(...$rootItemIds);
        }
        $this->operationsService->inMemoryConnectionsService->releases->add($agentConnectionRelease);
    }

    protected function buildFolderBoundaries(string ...$rootItemIds): AgentConnectionScopeBoundaries
    {
        $scopeBoundaries = [];
        foreach ($rootItemIds as $rootItemId) {
            $scopeBoundaries[] = AgentConnectionScopeBoundary::of('FOLDER', $rootItemId);
        }
        return AgentConnectionScopeBoundaries::ofBoundaries(...$scopeBoundaries);
    }
}
