<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMainMark;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMainMarks;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionDrivePlaceLevelsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Tests\Agents\Support\Connections\DrivePlaceLevelGateAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The connections redesign: the steps a picker offers per capability, the folder step of a team in the grant (stored
 * as a FOLDER_LEVEL line, kept across a replaced release, never taken from a request), the owner's place in the main
 * marks, the account page link, and the gate that lowers a file write in a team's folder to the folder's step.
 */
class AgentConnectionsRedesignTest extends UnitTestCase
{
    public function testEachCapabilityOffersOnlyItsDistinctStepsAndAStoredLevelReadsAsItsStep(): void
    {
        self::assertSame(['READ', 'WRITE_WITH_APPROVAL', 'DELETE_WITH_APPROVAL', 'SEND_BY_RULE'], AgentConnectionPermission::stepsOfCapability(AgentConnectionPermission::CAPABILITY_CONTACTS));
        self::assertNotContains(AgentConnectionPermission::LEVEL_DRAFT, AgentConnectionPermission::stepsOfCapability(AgentConnectionPermission::CAPABILITY_CALENDAR), 'a calendar draft adds nothing');
        self::assertNotContains(AgentConnectionPermission::LEVEL_OFF, AgentConnectionPermission::stepsOfCapability(AgentConnectionPermission::CAPABILITY_MAIL));
        self::assertSame(AgentConnectionPermission::LEVEL_DRAFT, AgentConnectionPermission::stepOfLevel(AgentConnectionPermission::CAPABILITY_CHAT, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL), 'CHAT write reads as its draft step');
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, AgentConnectionPermission::stepOfLevel(AgentConnectionPermission::CAPABILITY_CONTACTS, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL));
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, AgentConnectionPermission::stepOfLevel(AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::LEVEL_OFF));
        foreach (AgentConnectionPermission::CAPABILITIES as $capability) {
            $steps = AgentConnectionPermission::stepsOfCapability($capability);
            $ranks = array_map(AgentConnectionPermission::rankOfLevel(...), $steps);
            $sortedRanks = $ranks;
            sort($sortedRanks);
            self::assertSame($sortedRanks, $ranks, $capability . ': lowest first');
            self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, end($steps), $capability . ': the highest level stays offered');
        }
    }

    public function testAFolderStepLivesInTheGrantAndIsNeverTakenFromARequest(): void
    {
        $releaseBoundaries = AgentConnectionScopeBoundaries::forDriveRootsOnly(['folder-a'])->withFolderLevel(4, AgentConnectionPermission::LEVEL_READ);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $releaseBoundaries->findFolderLevel(4));
        self::assertNull($releaseBoundaries->findFolderLevel(5), 'no line: as the account');
        self::assertSame(['folder-a'], $releaseBoundaries->getValuesOfKind(AgentConnectionScopeBoundary::KIND_FOLDER), 'the folder line opens nothing new');
        self::assertStringContainsString('FOLDER_LEVEL:4=READ', $releaseBoundaries->fingerprintText());

        $changedBoundaries = $releaseBoundaries->withFolderLevel(4, AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL);
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, $changedBoundaries->findFolderLevel(4), 'one line per folder');
        self::assertNull($changedBoundaries->withFolderLevel(4, null)->findFolderLevel(4), 'null = as the account');

        self::assertNull($releaseBoundaries->normalized()->findFolderLevel(4), 'a request never sets a folder step');
        $requestBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_LABEL, 'INBOX'));
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $requestBoundaries->withSystemBoundariesOf($releaseBoundaries)->findFolderLevel(4), 'a stored folder step stays under a request');

        $replacingBoundaries = AgentConnectionScopeBoundaries::newInstance()->withFolderLevelsOf($releaseBoundaries);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $replacingBoundaries->findFolderLevel(4), 'a release that replaces another keeps the folder steps');
        $ownBoundaries = AgentConnectionScopeBoundaries::newInstance()->withFolderLevel(4, AgentConnectionPermission::LEVEL_SEND_BY_RULE)->withFolderLevelsOf($releaseBoundaries);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $ownBoundaries->findFolderLevel(4), 'its own step wins');
    }

    public function testTheOwnersPlaceIsAMainMarkWithoutASpace(): void
    {
        $mainMarks = AgentConnectionMainMarks::newInstance();
        $ownerMark = AgentConnectionMainMark::of(null, AgentConnectionPermission::CAPABILITY_FILES);
        $spaceMark = AgentConnectionMainMark::of(2, AgentConnectionPermission::CAPABILITY_FILES);
        $mainMarks->add($ownerMark);
        $mainMarks->add($spaceMark);
        self::assertCount(2, $mainMarks->getElements(), 'owner and space are two marks');
        self::assertSame([2], $mainMarks->getAgentSpaceIdsOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'the owner\'s place is no space');
    }

    public function testTheAccountPageLinkNamesTheConnectionAndTheTab(): void
    {
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        $pageUrl = $agentConnectionsConfiguration->buildConnectionPageUrl(12, AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_RIGHTS, ['capability' => 'MAIL', 'refusal' => 90]);
        self::assertStringEndsWith(rtrim($agentConnectionsConfiguration->getSettingsPagePath(), '/') . '/12/rights?capability=MAIL&refusal=90', $pageUrl);
    }

    public function testAFileWriteInATeamsFolderIsLoweredToTheFoldersStep(): void
    {
        $operationsService = $this->buildTeamFolderGate(AgentConnectionPermission::LEVEL_READ);
        try {
            $operationsService->runOutwardStep(static::buildTeamFileWrite(AgentConnectionAccess::KIND_RELEASE));
            self::fail('a folder at READ for the team refuses the write');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('the folder allows FILES only at level READ', $refused->getMessage());
        }
        self::assertSame([], $operationsService->recordedOutcomes, 'no provider call');
        self::assertSame(['READ'], $operationsService->recordedRefusalLevels);
    }

    public function testTheFoldersStepDoesNotApplyToTheOwnersOwnReach(): void
    {
        $operationsService = $this->buildTeamFolderGate(AgentConnectionPermission::LEVEL_READ);
        $operationsService->runOutwardStep(static::buildTeamFileWrite(AgentConnectionAccess::KIND_OWNER));
        self::assertSame(['provider'], $operationsService->recordedOutcomes, 'the owner works with the account\'s level');
        self::assertSame([], $operationsService->recordedRefusalLevels);
    }

    public function testAFolderStepAboveTheNeedLetsTheWriteThrough(): void
    {
        $operationsService = $this->buildTeamFolderGate(AgentConnectionPermission::LEVEL_SEND_BY_RULE);
        $operationsService->runOutwardStep(static::buildTeamFileWrite(AgentConnectionAccess::KIND_RELEASE));
        self::assertSame(['provider'], $operationsService->recordedOutcomes);
    }

    protected function buildTeamFolderGate(string $teamFolderLevel): DrivePlaceLevelGateAgentConnectionOperationsService
    {
        $drivePlaceLevelsService = new class($teamFolderLevel) extends AgentConnectionDrivePlaceLevelsService {
            public function __construct(public string $teamFolderLevel)
            {
            }

            public function findTeamFolderLevelsOfSpace(AgentConnection $agentConnection, int $agentSpaceId): array
            {
                return [4 => $this->teamFolderLevel];
            }

            public function findTeamFolderLevelOfOperation(AgentConnectionOperation $agentConnectionOperation, DriveAgentConnectionAdapter $driveAdapter): ?string
            {
                return $agentConnectionOperation->accessKind === AgentConnectionAccess::KIND_RELEASE ? $this->teamFolderLevel : null;
            }
        };
        $driveAdapter = $this->createStub(DriveAgentConnectionAdapter::class);
        return new class($drivePlaceLevelsService, $driveAdapter) extends DrivePlaceLevelGateAgentConnectionOperationsService {
            /** @var string[] */
            public array $recordedRefusalLevels = [];

            public function __construct(public AgentConnectionDrivePlaceLevelsService $fixtureDrivePlaceLevelsService, public ?DriveAgentConnectionAdapter $fixtureDriveAdapter)
            {
                parent::__construct();
            }

            protected function getDrivePlaceLevelsService(): AgentConnectionDrivePlaceLevelsService
            {
                return $this->fixtureDrivePlaceLevelsService;
            }

            protected function findDriveAdapterOfConnection(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
            {
                return $this->fixtureDriveAdapter;
            }

            protected function recordPermissionRefusal(AgentConnectionOperation $agentConnectionOperation, string $limitKind, string $effectiveLevel, string $neededLevel, ?string $note): void
            {
                $this->recordedRefusalLevels[] = $effectiveLevel;
            }
        };
    }

    protected static function buildTeamFileWrite(string $accessKind): AgentConnectionOperation
    {
        $agentConnection = new AgentConnection();
        $agentConnection->id = 31;
        $agentConnection->displayName = 'Team drive';
        $agentConnectionOperation = AgentConnectionOperation::create($agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_UPDATE, 'renameFile', 12, null);
        $agentConnectionOperation->agentSpaceId = 2;
        $agentConnectionOperation->accessKind = $accessKind;
        $stepArguments = $agentConnectionOperation->stepArguments;
        [$stepArguments->stepKind, $stepArguments->itemId, $stepArguments->fileName] = [AgentConnectionDriveStepsService::STEP_RENAME, 'item-1', 'New.txt'];
        $agentConnectionOperation->approvalSummary = 'renameFile in Marketing';
        $agentConnectionOperation->approvalContent = 'The step.';
        return $agentConnectionOperation;
    }
}
