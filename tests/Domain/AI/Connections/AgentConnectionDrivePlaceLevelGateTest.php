<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDrivePlaceLevel;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionApprovalPendingException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Tests\Agents\Support\Connections\DrivePlaceLevelGateAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\Connections\RecordingOwnerConsentsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The FILES level of a place decides every file write of the agent in it, on each tool path (rename, move, trash,
 * create): READ refuses the write with a text that names the place (an approved request too), WRITE_WITH_APPROVAL
 * always asks the owner (the consent step while the owner is there, an approval request in an unattended run) even
 * where the connection's rule would write, SEND_BY_RULE writes without a yes — a trash included — while the
 * connection's own level is SEND_BY_RULE, never after an untrusted read of the turn and never above a lower
 * connection. A place without a level keeps the connection's rule.
 */
class AgentConnectionDrivePlaceLevelGateTest extends UnitTestCase
{
    /** @return array<string, array{0: string}> */
    public static function toolPaths(): array
    {
        return ['renameFile' => ['renameFile'], 'moveItem' => ['moveItem'], 'trashDriveItem' => ['trashDriveItem'], 'createFile' => ['createFile']];
    }

    #[DataProvider('toolPaths')]
    public function testAReadOnlyPlaceRefusesEveryWriteAndNamesThePlace(string $toolName): void
    {
        $operationsService = static::buildGate(AgentConnectionPermission::LEVEL_READ);
        try {
            $operationsService->runOutwardStep(static::buildFileWrite($toolName));
            self::fail('a read-only place refuses ' . $toolName);
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('The place "Marketing" of the connection "Team drive" is set to read only', $refused->getMessage());
            self::assertStringContainsString('Nothing was done', $refused->getMessage());
        }
        self::assertSame([], $operationsService->recordedOutcomes, 'no provider call, no approval request');
        self::assertSame([AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD], $operationsService->auditedOutcomes);
    }

    public function testAnApprovedRequestIsRefusedOnceThePlaceIsReadOnly(): void
    {
        $operationsService = static::buildGate(AgentConnectionPermission::LEVEL_READ);
        $agentConnectionOperation = static::buildFileWrite('renameFile');
        $agentConnectionOperation->approvedRequestId = 55;

        $this->expectException(AgentConnectionRefusedException::class);
        $operationsService->runOutwardStep($agentConnectionOperation);
    }

    #[DataProvider('toolPaths')]
    public function testAPlaceWithConsentAsksInAnUnattendedRunAlthoughTheRuleWouldWrite(string $toolName): void
    {
        $operationsService = static::buildGate(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        try {
            $operationsService->runOutwardStep(static::buildFileWrite($toolName));
            self::fail('with consent: a person approves first');
        } catch (AgentConnectionApprovalPendingException) {
            self::assertSame(['approvalRequest'], $operationsService->recordedOutcomes);
        }
    }

    #[DataProvider('toolPaths')]
    public function testAPlaceWithConsentAsksTheOwnerThroughTheConsentStep(string $toolName): void
    {
        $operationsService = static::buildGate(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $operationsService->isUnattended = false;
        $recordingOwnerConsentsService = new RecordingOwnerConsentsService();
        $operationsService->ownerConsentsService = $recordingOwnerConsentsService;
        try {
            $operationsService->runOutwardStep(static::buildFileWrite($toolName));
            self::fail('with consent: the owner says yes first');
        } catch (OwnerConsentMissingException) {
            self::assertCount(1, $recordingOwnerConsentsService->askedRequests, 'the package\'s consent step asked once');
            self::assertSame([], $operationsService->recordedOutcomes, 'nothing written before the yes');
        }
    }

    #[DataProvider('toolPaths')]
    public function testAPlaceWithoutConsentWritesWithoutAYesAndWithoutARuleATrashIncluded(string $toolName): void
    {
        $operationsService = static::buildGate(AgentConnectionPermission::LEVEL_SEND_BY_RULE);
        $operationsService->isCoveredByRuleFixture = false;

        $operationsService->runOutwardStep(static::buildFileWrite($toolName));

        self::assertSame(['provider'], $operationsService->recordedOutcomes);
    }

    public function testAPlaceWithoutConsentStillAsksAfterAnUntrustedRead(): void
    {
        $operationsService = static::buildGate(AgentConnectionPermission::LEVEL_SEND_BY_RULE);
        $operationsService->fixtureUntrustedSignalLabels = ['chat message read along'];

        $this->expectException(AgentConnectionApprovalPendingException::class);
        $operationsService->runOutwardStep(static::buildFileWrite('createFile'));
    }

    public function testAPlaceWithoutConsentIsNeverAboveALowerConnection(): void
    {
        $operationsService = static::buildGate(AgentConnectionPermission::LEVEL_SEND_BY_RULE);
        $operationsService->fixtureLevel = AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL;

        $this->expectException(AgentConnectionApprovalPendingException::class);
        $operationsService->runOutwardStep(static::buildFileWrite('trashDriveItem'));
    }

    public function testAPlaceWithoutALevelKeepsTheConnectionsRule(): void
    {
        $writeByRule = static::buildGate(null);
        $writeByRule->runOutwardStep(static::buildFileWrite('renameFile'));
        self::assertSame(['provider'], $writeByRule->recordedOutcomes, 'SEND_BY_RULE and covered by the rule: written');

        $trashByRule = static::buildGate(null);
        try {
            $trashByRule->runOutwardStep(static::buildFileWrite('trashDriveItem'));
            self::fail('a removal always needs a yes without a place level');
        } catch (AgentConnectionApprovalPendingException) {
            self::assertSame(['approvalRequest'], $trashByRule->recordedOutcomes);
        }
    }

    protected static function buildGate(?string $placeFilesLevel): DrivePlaceLevelGateAgentConnectionOperationsService
    {
        $operationsService = new DrivePlaceLevelGateAgentConnectionOperationsService();
        if ($placeFilesLevel !== null) {
            $agentConnectionDriveRoot = new AgentConnectionDriveRoot();
            $agentConnectionDriveRoot->id = 4;
            $agentConnectionDriveRoot->itemName = 'Marketing';
            $operationsService->fixturePlaceLevel = AgentConnectionDrivePlaceLevel::of($agentConnectionDriveRoot, $placeFilesLevel);
        }
        return $operationsService;
    }

    protected static function buildFileWrite(string $toolName): AgentConnectionOperation
    {
        $agentConnection = new AgentConnection();
        $agentConnection->id = 31;
        $agentConnection->displayName = 'Team drive';
        $operation = match ($toolName) {
            'trashDriveItem' => AgentConnectionAction::OPERATION_DELETE,
            'createFile' => AgentConnectionAction::OPERATION_CREATE,
            default => AgentConnectionAction::OPERATION_UPDATE,
        };
        $agentConnectionOperation = AgentConnectionOperation::create($agentConnection, AgentConnectionPermission::CAPABILITY_FILES, $operation, $toolName, 12, null);
        $stepArguments = $agentConnectionOperation->stepArguments;
        match ($toolName) {
            'renameFile' => [$stepArguments->stepKind, $stepArguments->itemId, $stepArguments->fileName] = [AgentConnectionDriveStepsService::STEP_RENAME, 'item-1', 'New.txt'],
            'moveItem' => [$stepArguments->stepKind, $stepArguments->itemId, $stepArguments->parentFolderId] = [AgentConnectionDriveStepsService::STEP_MOVE, 'item-1', 'folder-2'],
            'trashDriveItem' => [$stepArguments->stepKind, $stepArguments->itemId] = [AgentConnectionDriveStepsService::STEP_TRASH, 'item-1'],
            default => [$stepArguments->fileName, $stepArguments->fileText, $stepArguments->parentFolderId] = ['Kickoff.txt', 'Start', 'folder-2'],
        };
        $agentConnectionOperation->approvalSummary = $toolName . ' in Marketing';
        $agentConnectionOperation->approvalContent = 'The step.';
        return $agentConnectionOperation;
    }
}
