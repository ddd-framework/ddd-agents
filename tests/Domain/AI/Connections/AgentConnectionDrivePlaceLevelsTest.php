<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoots;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Tests\Agents\Support\Connections\FixtureDrivePlaceLevelsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The FILES level of a place: the effective level is the lower of the place's and the connection's (never above the
 * connection; WRITE_WITH_APPROVAL leaves every write level that still asks); the place that decides a write is the
 * strictest of the places its item and its target folder lie in (a rule root through what it stands for); a place
 * level is validated and refused above the connection; before the DDL every place inherits and the write answers 409.
 */
class AgentConnectionDrivePlaceLevelsTest extends UnitTestCase
{
    public function testTheEffectiveLevelIsTheLowerOfPlaceAndConnection(): void
    {
        $expectedLevels = [
            // place level, connection level, effective level
            [null, AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL],
            [AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionPermission::LEVEL_READ],
            [AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::LEVEL_OFF, AgentConnectionPermission::LEVEL_OFF],
            [AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL],
            [AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL],
            [AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::LEVEL_READ],
            [AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL],
            [AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionPermission::LEVEL_SEND_BY_RULE],
            ['SOMETHING_ELSE', AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionPermission::LEVEL_READ],
        ];
        foreach ($expectedLevels as [$placeLevel, $connectionLevel, $effectiveLevel]) {
            $agentConnectionDriveRoot = new AgentConnectionDriveRoot();
            $agentConnectionDriveRoot->filesLevel = $placeLevel;
            self::assertSame($effectiveLevel, $agentConnectionDriveRoot->findEffectiveFilesLevelUnder($connectionLevel), ($placeLevel ?? 'null') . ' under ' . $connectionLevel);
        }
    }

    public function testTheDrivesAnswerCarriesTheEffectiveLevelOfEveryPlace(): void
    {
        $placeLevelsService = new FixtureDrivePlaceLevelsService();
        $placeLevelsService->fixtureConnectionFilesLevel = AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL;
        $agentConnectionDriveRoots = new AgentConnectionDriveRoots();
        $readOnlyRoot = static::buildRoot(1, 'folder-a', AgentConnectionPermission::LEVEL_READ);
        $inheritingRoot = static::buildRoot(2, 'folder-b', null);
        $agentConnectionDriveRoots->add($readOnlyRoot);
        $agentConnectionDriveRoots->add($inheritingRoot);

        $placeLevelsService->fillEffectiveFilesLevels(static::buildConnection(), $agentConnectionDriveRoots);

        self::assertSame(AgentConnectionPermission::LEVEL_READ, $readOnlyRoot->effectiveFilesLevel);
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, $inheritingRoot->effectiveFilesLevel);
    }

    public function testTheStrictestPlaceOfItemAndTargetDecides(): void
    {
        $placeLevelsService = new FixtureDrivePlaceLevelsService();
        $placeLevelsService->fixtureRoots = [
            static::buildRoot(1, 'archive', AgentConnectionPermission::LEVEL_READ),
            static::buildRoot(2, 'sales', null),
            static::buildRoot(3, 'drafts', AgentConnectionPermission::LEVEL_SEND_BY_RULE),
            static::buildRoot(4, 'drafts-review', AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL),
        ];
        $placeLevelsService->fixtureChainDriveScopeService->chainsByItemId = [
            'offer.pdf' => ['offer.pdf', 'sales'],
            'note.txt' => ['note.txt', 'drafts'],
            'draft.txt' => ['draft.txt', 'drafts-review', 'drafts'],
            'old' => ['old', 'archive'],
        ];

        $moveIntoArchive = $placeLevelsService->findPlaceFilesLevelOfOperation(static::buildMove('offer.pdf', 'old'), $this->createMock(DriveAgentConnectionAdapter::class));
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $moveIntoArchive?->filesLevel, 'a move into a read-only place is a write there');
        self::assertSame('archive-name', $moveIntoArchive?->placeName);

        $renameInDrafts = $placeLevelsService->findPlaceFilesLevelOfOperation(static::buildMove('note.txt', null), $this->createMock(DriveAgentConnectionAdapter::class));
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $renameInDrafts?->filesLevel);

        $nested = $placeLevelsService->findPlaceFilesLevelOfOperation(static::buildMove('draft.txt', null), $this->createMock(DriveAgentConnectionAdapter::class));
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $nested?->filesLevel, 'a nested place with consent wins over its parent without');

        $fromInheritingIntoWithoutConsent = $placeLevelsService->findPlaceFilesLevelOfOperation(static::buildMove('offer.pdf', 'note.txt'), $this->createMock(DriveAgentConnectionAdapter::class));
        self::assertNull($fromInheritingIntoWithoutConsent, 'a place without a level keeps the connection\'s rule over a place without consent');
    }

    public function testARuleRootDecidesThroughWhatItStandsFor(): void
    {
        $placeLevelsService = new FixtureDrivePlaceLevelsService();
        $myDriveRoot = static::buildRoot(7, null, AgentConnectionPermission::LEVEL_READ);
        $myDriveRoot->rootKind = AgentConnectionDriveRoot::KIND_MY_DRIVE;
        $myDriveRoot->itemName = 'My Drive';
        $placeLevelsService->fixtureRoots = [$myDriveRoot];
        $placeLevelsService->ruleItemIdsByKind = [AgentConnectionDriveRoot::KIND_MY_DRIVE => ['my-drive-top']];
        $placeLevelsService->fixtureChainDriveScopeService->chainsByItemId = ['cv.pdf' => ['cv.pdf', 'jobs', 'my-drive-top']];

        $placeLevel = $placeLevelsService->findPlaceFilesLevelOfOperation(static::buildMove('cv.pdf', null), $this->createMock(DriveAgentConnectionAdapter::class));

        self::assertTrue($placeLevel?->isReadOnly());
        self::assertSame('My Drive', $placeLevel?->placeName);
    }

    public function testNothingIsReadAtTheProviderWithoutAPlaceLevelOrBeforeTheDdl(): void
    {
        $withoutLevels = new FixtureDrivePlaceLevelsService();
        $withoutLevels->fixtureRoots = [static::buildRoot(1, 'sales', null)];
        self::assertNull($withoutLevels->findPlaceFilesLevelOfOperation(static::buildMove('offer.pdf', null), $this->createMock(DriveAgentConnectionAdapter::class)));
        self::assertSame([], $withoutLevels->fixtureChainDriveScopeService->askedItemIds);

        $beforeTheDdl = new FixtureDrivePlaceLevelsService();
        $beforeTheDdl->isColumnPresent = false;
        $beforeTheDdl->fixtureRoots = [static::buildRoot(1, 'sales', AgentConnectionPermission::LEVEL_READ)];
        self::assertNull($beforeTheDdl->findPlaceFilesLevelOfOperation(static::buildMove('offer.pdf', null), $this->createMock(DriveAgentConnectionAdapter::class)), 'every place inherits before the DDL');
    }

    public function testAnEndedRootIsNoPlaceOfAWrite(): void
    {
        $placeLevelsService = new FixtureDrivePlaceLevelsService();
        $revokedRoot = static::buildRoot(1, 'sales', AgentConnectionPermission::LEVEL_READ);
        $revokedRoot->status = AgentConnectionDriveRoot::STATUS_REVOKED;
        $placeLevelsService->fixtureRoots = [$revokedRoot];

        self::assertNull($placeLevelsService->findPlaceFilesLevelOfOperation(static::buildMove('sales', null), $this->createMock(DriveAgentConnectionAdapter::class)));
    }

    public function testAPlaceLevelIsStoredValidatedAndNeverAboveTheConnection(): void
    {
        $placeLevelsService = new FixtureDrivePlaceLevelsService();
        $placeLevelsService->fixtureConnectionFilesLevel = AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL;
        $agentConnection = static::buildConnection();
        $agentConnectionDriveRoot = static::buildRoot(5, 'sales', null);

        $placeLevelsService->setFilesLevelOfPlace($agentConnection, $agentConnectionDriveRoot, ' write_with_approval ');
        self::assertSame([5 => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL], $placeLevelsService->storedLevelsByRootId);
        $placeLevelsService->setFilesLevelOfPlace($agentConnection, $agentConnectionDriveRoot, null);
        self::assertSame([5 => null], $placeLevelsService->storedLevelsByRootId, 'null: as the connection');

        foreach ([
            [AgentConnectionPermission::LEVEL_SEND_BY_RULE, 'above the FILES level of the connection "Team drive" (WRITE_WITH_APPROVAL)'],
            [AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, 'filesLevel: one of READ, WRITE_WITH_APPROVAL, SEND_BY_RULE'],
            ['ANYTHING', 'filesLevel: one of'],
        ] as [$requestedLevel, $expectedReason]) {
            try {
                $placeLevelsService->setFilesLevelOfPlace($agentConnection, $agentConnectionDriveRoot, $requestedLevel);
                self::fail('refused: ' . $requestedLevel);
            } catch (AgentConnectionRefusedException $refused) {
                self::assertStringContainsString($expectedReason, $refused->getMessage());
            }
        }
        self::assertSame([5 => null], $placeLevelsService->storedLevelsByRootId, 'a refused level stores nothing');

        $placeLevelsService->fixtureConnectionFilesLevel = AgentConnectionPermission::LEVEL_OFF;
        $this->expectException(AgentConnectionRefusedException::class);
        $placeLevelsService->setFilesLevelOfPlace($agentConnection, $agentConnectionDriveRoot, AgentConnectionPermission::LEVEL_READ);
    }

    public function testAnEndedPlaceOrARootOfAnotherConnectionIsRefused(): void
    {
        $placeLevelsService = new FixtureDrivePlaceLevelsService();
        $lostRoot = static::buildRoot(5, 'sales', null);
        $lostRoot->status = AgentConnectionDriveRoot::STATUS_LOST;
        $foreignRoot = static::buildRoot(6, 'other', null);
        $foreignRoot->agentConnectionId = 99;
        foreach ([[$lostRoot, 'has ended'], [$foreignRoot, 'no root of this connection']] as [$agentConnectionDriveRoot, $expectedReason]) {
            try {
                $placeLevelsService->setFilesLevelOfPlace(static::buildConnection(), $agentConnectionDriveRoot, AgentConnectionPermission::LEVEL_READ);
                self::fail($expectedReason);
            } catch (AgentConnectionRefusedException $refused) {
                self::assertStringContainsString($expectedReason, $refused->getMessage());
            }
        }
        self::assertSame([], $placeLevelsService->storedLevelsByRootId);
    }

    public function testBeforeTheDdlTheWriteAnswersAConflictAndStoresNothing(): void
    {
        $placeLevelsService = new FixtureDrivePlaceLevelsService();
        $placeLevelsService->isColumnPresent = false;
        try {
            $placeLevelsService->setFilesLevelOfPlace(static::buildConnection(), static::buildRoot(5, 'sales', null), AgentConnectionPermission::LEVEL_READ);
            self::fail('409 before the DDL');
        } catch (ConflictException $conflict) {
            self::assertStringContainsString('column filesLevel of the table AgentConnectionDriveRoots', $conflict->getMessage());
        }
        self::assertSame([], $placeLevelsService->storedLevelsByRootId);
    }

    protected static function buildRoot(int $id, ?string $itemId, ?string $filesLevel): AgentConnectionDriveRoot
    {
        $agentConnectionDriveRoot = new AgentConnectionDriveRoot();
        $agentConnectionDriveRoot->id = $id;
        $agentConnectionDriveRoot->agentConnectionId = 31;
        $agentConnectionDriveRoot->itemId = $itemId;
        $agentConnectionDriveRoot->itemName = $itemId !== null ? $itemId . '-name' : null;
        $agentConnectionDriveRoot->rootKind = AgentConnectionDriveRoot::KIND_FOLDER;
        $agentConnectionDriveRoot->status = AgentConnectionDriveRoot::STATUS_ACTIVE;
        $agentConnectionDriveRoot->filesLevel = $filesLevel;
        return $agentConnectionDriveRoot;
    }

    protected static function buildConnection(): AgentConnection
    {
        $agentConnection = new AgentConnection();
        $agentConnection->id = 31;
        $agentConnection->displayName = 'Team drive';
        return $agentConnection;
    }

    protected static function buildMove(string $itemId, ?string $targetFolderId): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create(static::buildConnection(), AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_UPDATE, 'moveItem', 12, null);
        $agentConnectionOperation->stepArguments->stepKind = $targetFolderId !== null ? AgentConnectionDriveStepsService::STEP_MOVE : AgentConnectionDriveStepsService::STEP_RENAME;
        $agentConnectionOperation->stepArguments->itemId = $itemId;
        $agentConnectionOperation->stepArguments->parentFolderId = $targetFolderId;
        return $agentConnectionOperation;
    }
}
