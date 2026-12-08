<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoots;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionApprovalPendingException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Tests\Agents\Support\Connections\FixtureDrivePlaceLevelsService;
use DDD\Tests\Agents\Support\Connections\LevelRefusingDrivePlaceLevelGateAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The facts `writesNeedConsent` and `deletesNeedConsent` of a root in the drive answers say what the outward gate does:
 * for every connection level × place level (and before the DDL of the column) the fact is compared with the gate's
 * own decision on a rename and a trash of an item in the place — refused = null, an approval request = true, written
 * = false. A place left as the connection asks before a delete under SEND_BY_RULE, a place set to SEND_BY_RULE does not.
 */
class AgentConnectionDrivePlaceConsentFactsTest extends UnitTestCase
{
    /** @var string a stored value no level knows: read as READ (fail closed) */
    protected const string UNKNOWN_PLACE_LEVEL = 'SOMETHING_ELSE';

    /** @return array<string, array{0: string, 1: string|null, 2: bool}> */
    public static function levelCombinations(): array
    {
        $levelCombinations = [];
        $placeLevels = [null, AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_SEND_BY_RULE, self::UNKNOWN_PLACE_LEVEL];
        foreach (AgentConnectionPermission::LEVELS as $connectionLevel) {
            foreach ($placeLevels as $placeLevel) {
                foreach ([true, false] as $isColumnPresent) {
                    $name = $connectionLevel . ' × ' . ($placeLevel ?? 'as the connection') . ($isColumnPresent ? '' : ' before the DDL');
                    $levelCombinations[$name] = [$connectionLevel, $placeLevel, $isColumnPresent];
                }
            }
        }
        return $levelCombinations;
    }

    #[DataProvider('levelCombinations')]
    public function testTheFactsOfAPlaceAreWhatTheGateDoes(string $connectionLevel, ?string $placeLevel, bool $isColumnPresent): void
    {
        $placeLevelsService = static::buildPlaceLevelsService($connectionLevel, $placeLevel, $isColumnPresent);
        $agentConnectionDriveRoot = $placeLevelsService->fixtureRoots[0];
        $agentConnectionDriveRoots = new AgentConnectionDriveRoots();
        $agentConnectionDriveRoots->add($agentConnectionDriveRoot);

        $placeLevelsService->fillEffectiveFilesLevels(static::buildConnection(), $agentConnectionDriveRoots);

        self::assertSame($this->runGate($placeLevelsService, $connectionLevel, 'renameFile'), $agentConnectionDriveRoot->writesNeedConsent, 'writesNeedConsent');
        self::assertSame($this->runGate($placeLevelsService, $connectionLevel, 'trashDriveItem'), $agentConnectionDriveRoot->deletesNeedConsent, 'deletesNeedConsent');
    }

    public function testAPlaceAsTheConnectionAsksBeforeADeleteAndAPlaceWithoutConsentDoesNot(): void
    {
        $inheriting = static::fillFactsOf(AgentConnectionPermission::LEVEL_SEND_BY_RULE, null, true);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $inheriting->effectiveFilesLevel);
        self::assertFalse($inheriting->writesNeedConsent);
        self::assertTrue($inheriting->deletesNeedConsent, 'the connection\'s rule: a removal always asks');

        $withoutConsent = static::fillFactsOf(AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionPermission::LEVEL_SEND_BY_RULE, true);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $withoutConsent->effectiveFilesLevel, 'the same effective level …');
        self::assertFalse($withoutConsent->writesNeedConsent);
        self::assertFalse($withoutConsent->deletesNeedConsent, '… but the place deletes without asking');
    }

    public function testBeforeTheDdlEveryPlaceHasTheFactsOfTheConnectionWithoutAnError(): void
    {
        $storedWithoutConsent = static::fillFactsOf(AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionPermission::LEVEL_SEND_BY_RULE, false);
        self::assertFalse($storedWithoutConsent->writesNeedConsent);
        self::assertTrue($storedWithoutConsent->deletesNeedConsent);

        $storedReadOnly = static::fillFactsOf(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_READ, false);
        self::assertTrue($storedReadOnly->writesNeedConsent);
        self::assertTrue($storedReadOnly->deletesNeedConsent);
    }

    public function testAnInactiveRootHasNoFacts(): void
    {
        $placeLevelsService = static::buildPlaceLevelsService(AgentConnectionPermission::LEVEL_SEND_BY_RULE, null, true);
        $revokedRoot = $placeLevelsService->fixtureRoots[0];
        $revokedRoot->status = AgentConnectionDriveRoot::STATUS_REVOKED;
        $agentConnectionDriveRoots = new AgentConnectionDriveRoots();
        $agentConnectionDriveRoots->add($revokedRoot);

        $placeLevelsService->fillEffectiveFilesLevels(static::buildConnection(), $agentConnectionDriveRoots);

        self::assertNull($revokedRoot->writesNeedConsent);
        self::assertNull($revokedRoot->deletesNeedConsent);
    }

    /**
     * The gate's decision on one step in the place: the place is found as the gate finds it (the fixture's roots and
     * chains), then the outward gate decides — null = refused, true = an approval request, false = written
     */
    protected function runGate(FixtureDrivePlaceLevelsService $placeLevelsService, string $connectionLevel, string $toolName): ?bool
    {
        $agentConnectionOperation = static::buildFileStep($toolName);
        $operationsService = new LevelRefusingDrivePlaceLevelGateAgentConnectionOperationsService();
        $operationsService->fixtureLevel = $connectionLevel;
        $operationsService->fixturePlaceLevel = $placeLevelsService->findPlaceFilesLevelOfOperation($agentConnectionOperation, $this->createMock(DriveAgentConnectionAdapter::class));
        try {
            $operationsService->runOutwardStep($agentConnectionOperation);
        } catch (AgentConnectionRefusedException) {
            return null;
        } catch (AgentConnectionApprovalPendingException) {
            self::assertSame(['approvalRequest'], $operationsService->recordedOutcomes);
            return true;
        }
        self::assertSame(['provider'], $operationsService->recordedOutcomes);
        return false;
    }

    protected static function fillFactsOf(string $connectionLevel, ?string $placeLevel, bool $isColumnPresent): AgentConnectionDriveRoot
    {
        $placeLevelsService = static::buildPlaceLevelsService($connectionLevel, $placeLevel, $isColumnPresent);
        $agentConnectionDriveRoots = new AgentConnectionDriveRoots();
        $agentConnectionDriveRoots->add($placeLevelsService->fixtureRoots[0]);
        $placeLevelsService->fillEffectiveFilesLevels(static::buildConnection(), $agentConnectionDriveRoots);
        return $placeLevelsService->fixtureRoots[0];
    }

    protected static function buildPlaceLevelsService(string $connectionLevel, ?string $placeLevel, bool $isColumnPresent): FixtureDrivePlaceLevelsService
    {
        $placeLevelsService = new FixtureDrivePlaceLevelsService();
        $placeLevelsService->fixtureConnectionFilesLevel = $connectionLevel;
        $placeLevelsService->isColumnPresent = $isColumnPresent;
        $agentConnectionDriveRoot = new AgentConnectionDriveRoot();
        $agentConnectionDriveRoot->id = 4;
        $agentConnectionDriveRoot->agentConnectionId = 31;
        $agentConnectionDriveRoot->itemId = 'marketing';
        $agentConnectionDriveRoot->itemName = 'Marketing';
        $agentConnectionDriveRoot->rootKind = AgentConnectionDriveRoot::KIND_FOLDER;
        $agentConnectionDriveRoot->status = AgentConnectionDriveRoot::STATUS_ACTIVE;
        $agentConnectionDriveRoot->filesLevel = $placeLevel;
        $placeLevelsService->fixtureRoots = [$agentConnectionDriveRoot];
        $placeLevelsService->fixtureChainDriveScopeService->chainsByItemId = ['item-1' => ['item-1', 'marketing']];
        return $placeLevelsService;
    }

    protected static function buildConnection(): AgentConnection
    {
        $agentConnection = new AgentConnection();
        $agentConnection->id = 31;
        $agentConnection->displayName = 'Team drive';
        return $agentConnection;
    }

    protected static function buildFileStep(string $toolName): AgentConnectionOperation
    {
        $operation = $toolName === 'trashDriveItem' ? AgentConnectionAction::OPERATION_DELETE : AgentConnectionAction::OPERATION_UPDATE;
        $agentConnectionOperation = AgentConnectionOperation::create(static::buildConnection(), AgentConnectionPermission::CAPABILITY_FILES, $operation, $toolName, 12, null);
        $agentConnectionOperation->stepArguments->stepKind = $toolName === 'trashDriveItem' ? AgentConnectionDriveStepsService::STEP_TRASH : AgentConnectionDriveStepsService::STEP_RENAME;
        $agentConnectionOperation->stepArguments->itemId = 'item-1';
        if ($toolName !== 'trashDriveItem') {
            $agentConnectionOperation->stepArguments->fileName = 'New.txt';
        }
        $agentConnectionOperation->approvalSummary = $toolName . ' in Marketing';
        $agentConnectionOperation->approvalContent = 'The step.';
        return $agentConnectionOperation;
    }
}
