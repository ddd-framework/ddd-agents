<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionDriveResultMcpResponseDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionItemMoveRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionItemRenameRequestDto;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * renameFile and moveItem of Agent.Connections.Files: each becomes ONE drive step (RENAME with the new name, MOVE with
 * the target folder) through the gate as an UPDATE (write level, the owner's yes, the roots checked again when it
 * runs); references and paths of both are resolved to the provider's ids and their connection; a name with a slash,
 * a move into itself or into another connection's drive is refused before anything is asked; both are outward actions,
 * so an evaluation run blocks them.
 */
class AgentConnectionsFilesRenameMoveTest extends UnitTestCase
{
    public function testARenameIsOneRenameStepWithTheNewName(): void
    {
        $filesPackage = $this->buildFilesPackage();
        $requestDto = new AgentConnectionItemRenameRequestDto();
        $requestDto->itemId = 'external/22';
        $requestDto->newName = ' Logo Stadtwerke alt.png ';

        $filesPackage->renameFile($requestDto, AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame('6', $filesPackage->writtenConnection, 'the connection the reference names');
        self::assertSame('logo-provider-id', $filesPackage->writtenItemId);
        self::assertSame(AgentConnectionAction::OPERATION_UPDATE, $filesPackage->writtenOperation);
        self::assertSame(AgentConnectionDriveStepsService::STEP_RENAME, $filesPackage->writtenStepArguments->stepKind);
        self::assertSame('Logo Stadtwerke alt.png', $filesPackage->writtenStepArguments->fileName);
        self::assertStringContainsString('external/22 to "Logo Stadtwerke alt.png"', $filesPackage->writtenApprovalSummary, 'the owner sees old reference and new name');
    }

    public function testAMoveIsOneMoveStepIntoTheResolvedFolder(): void
    {
        $filesPackage = $this->buildFilesPackage();
        $requestDto = new AgentConnectionItemMoveRequestDto();
        $requestDto->itemId = 'external/22';
        $requestDto->targetFolderId = 'drivespaces/Vertrieb/Archiv';

        $filesPackage->moveItem($requestDto, AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame('logo-provider-id', $filesPackage->writtenItemId);
        self::assertSame(AgentConnectionDriveStepsService::STEP_MOVE, $filesPackage->writtenStepArguments->stepKind);
        self::assertSame('archive-folder-id', $filesPackage->writtenStepArguments->parentFolderId);
        self::assertSame(AgentConnectionAction::OPERATION_UPDATE, $filesPackage->writtenOperation);
    }

    public function testANameWithASlashIsRefusedBeforeAnythingIsAsked(): void
    {
        $filesPackage = $this->buildFilesPackage();
        $requestDto = new AgentConnectionItemRenameRequestDto();
        $requestDto->itemId = 'external/22';
        $requestDto->newName = 'Archiv/Logo.png';
        try {
            $filesPackage->renameFile($requestDto, AgentToolCallProvenance::forEvalHarness(null));
            self::fail('a slash names a folder, not a name');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('moveItem', $refused->getMessage());
        }
        self::assertNull($filesPackage->writtenItemId, 'nothing reached the gate');
    }

    public function testAMoveIntoItselfOrIntoAnotherDriveIsRefused(): void
    {
        $filesPackage = $this->buildFilesPackage();
        $intoItself = new AgentConnectionItemMoveRequestDto();
        $intoItself->itemId = 'external/30';
        $intoItself->targetFolderId = 'external/30';
        $intoOtherDrive = new AgentConnectionItemMoveRequestDto();
        $intoOtherDrive->itemId = 'external/22';
        $intoOtherDrive->targetFolderId = 'external/41';
        foreach ([[$intoItself, 'not moved into itself'], [$intoOtherDrive, 'different connected drives']] as [$requestDto, $expectedReason]) {
            try {
                $filesPackage->moveItem($requestDto, AgentToolCallProvenance::forEvalHarness(null));
                self::fail('refused: ' . $expectedReason);
            } catch (AgentConnectionRefusedException $refused) {
                self::assertStringContainsString($expectedReason, $refused->getMessage());
            }
        }
        self::assertNull($filesPackage->writtenItemId);
    }

    public function testBothAreOutwardActionsSoAnEvaluationRunBlocksThem(): void
    {
        foreach (['renameFile', 'trashDriveItem', 'moveItem'] as $toolName) {
            $effectAttributes = (new ReflectionMethod(AgentConnectionsFilesMCPPackage::class, $toolName))->getAttributes(MCPToolEffect::class);
            self::assertCount(1, $effectAttributes, $toolName);
            self::assertTrue($effectAttributes[0]->newInstance()->isOutwardAction, $toolName . ' is an outward action like trashDriveItem');
        }
    }

    public function testCreateFileIsCalledDirectlyWithoutAListingOrAQuestionBefore(): void
    {
        $skillText = (string)preg_replace('/\\s+/', ' ', (string)file_get_contents(dirname(__DIR__, 4) . '/config/app/AI/Skills/Agent/Connections/Files.md'));
        self::assertStringContainsString('A file into a connected drive: `createFile` directly with the folder of the hit', $skillText);
        self::assertStringContainsString('no `listConnections` before, no second skill load', $skillText);
        self::assertStringContainsString('The call itself asks the owner for the yes and names account, connection, drive and target path: no `askOwner` before it.', $skillText);
        self::assertStringNotContainsString('ask once, naming account', $skillText);
        $toolDocComment = (string)(new ReflectionMethod(AgentConnectionsFilesMCPPackage::class, 'createFile'))->getDocComment();
        self::assertStringContainsString('no askOwner before it', $toolDocComment);
        self::assertStringNotContainsString('get a yes first', $toolDocComment);
    }

    protected function buildFilesPackage(): AgentConnectionsFilesMCPPackage
    {
        return new class () extends AgentConnectionsFilesMCPPackage {
            /** @var array<string, array{0: string, 1: string}> reference or path → provider id and connection */
            protected array $resolvedReferences = [
                'external/22' => ['logo-provider-id', '6'],
                'external/30' => ['folder-provider-id', '6'],
                'drivespaces/Vertrieb/Archiv' => ['archive-folder-id', '6'],
                'external/41' => ['other-drive-folder-id', '7'],
            ];
            public ?string $writtenConnection = null;
            public ?string $writtenItemId = null;
            public ?string $writtenOperation = null;
            public ?AgentConnectionStepArguments $writtenStepArguments = null;
            public string $writtenApprovalSummary = '';

            public function __construct()
            {
            }

            protected function resolveItemReference(object $requestDto, AgentToolCallProvenance $callProvenance): void
            {
                [$providerItemId, $connection] = $this->resolvedReferences[(string)$requestDto->itemId] ?? [(string)$requestDto->itemId, $requestDto->connection];
                $requestDto->itemId = $providerItemId;
                $requestDto->connection = $connection;
            }

            protected function runDriveWrite(?string $connectionReference, string $itemId, AgentToolCallProvenance $callProvenance, string $toolName, string $operation, AgentConnectionStepArguments $stepArguments, string $approvalSummary, string $approvalContent, string $note): AgentConnectionDriveResultMcpResponseDto
            {
                $this->writtenConnection = $connectionReference;
                $this->writtenItemId = $itemId;
                $this->writtenOperation = $operation;
                $this->writtenStepArguments = $stepArguments;
                $this->writtenApprovalSummary = $approvalSummary;
                return new AgentConnectionDriveResultMcpResponseDto();
            }
        };
    }
}
