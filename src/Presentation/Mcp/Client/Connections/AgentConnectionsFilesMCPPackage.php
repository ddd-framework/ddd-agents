<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections;

use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionUnsafeNameException;
use DDD\Domain\AI\Entities\Connections\AgentConnectionToolOperation;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsAccountRights;
use DDD\Domain\AI\Entities\MCPPackages\MCPRequiresAccountRights;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionItemReference;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionFileCreateRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionResultMcpResponseDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionDriveItemRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionDriveResultMcpResponseDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionItemMoveRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionItemRenameRequestDto;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;

/**
 * The file actions of a connected drive that no base tool covers (skill `Agent.Connections.Files`, package id
 * `agent.connections.files`): create a text file, rename or move an item, move an item to the trash, each with
 * approval. Finding,
 * listing, reading and copying are the base tools of Agent.Files; native documents are
 * {@see AgentConnectionsDocumentsMCPPackage}. Every call stays inside the folders released for the connection and for
 * the space it is reached through.
 */
#[MCPRequiresAccountRights(AgentConnectionsAccountRights::USE_AGENT_CONNECTIONS)]
class AgentConnectionsFilesMCPPackage extends AgentConnectionsBaseMCPPackage
{
    use AgentConnectionsDriveToolsTrait;

    public const string CAPABILITY = AgentConnectionPermission::CAPABILITY_FILES;

    public static ?string $name = 'agent.connections.files';

    public static ?string $description = 'A connected drive inside its released roots: create a text file, rename or move an item, or move an item to the trash, each with approval.';

    /**
     * CREATES a text file in a released folder. Call it directly with the folder: the call itself asks the owner for the
     * yes and names account, connection, drive and target path (no askOwner before it).
     *
     * @example {"name": "Kickoff.txt", "text": "Start on 1 April", "parentFolderId": "drivespaces/Sales"}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_CREATE)]
    #[MCPToolEffect(MCPToolEffect::WRITE, identicalRepeatDoesNewWork: true, isOutwardAction: true)]
    #[MCPToolSummary('Create a text file in a released folder of a connected drive; needs the owner\'s yes.')]
    public function createFile(AgentConnectionFileCreateRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
        $unsafeNameException = AgentConnectionUnsafeNameException::findForNewName($requestDto->name, 'name refused: ');
        if ($unsafeNameException !== null) {
            throw $unsafeNameException;
        }
        if ($requestDto->parentFolderId !== null && trim($requestDto->parentFolderId) !== '') {
            // a path or reference as findFiles and listFiles answer them names the folder and its connection
            $folderReference = AgentConnectionItemReference::of(trim($requestDto->parentFolderId), $requestDto->connection);
            $this->resolveItemReference($folderReference, $callProvenance);
            $requestDto->parentFolderId = (string)$folderReference->itemId;
            $requestDto->connection = $folderReference->connection;
        }
        $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection);
        $allowedFolderIds = $this->findAllowedFolderIds($agentConnection, $callProvenance);
        if ($allowedFolderIds !== [] && !in_array((string)$requestDto->parentFolderId, $allowedFolderIds, true)) {
            throw new AgentConnectionRefusedException('Name one of the released folders as parentFolderId: ' . implode(', ', $allowedFolderIds) . '.');
        }
        $agentConnectionOperation = $this->createOperation($agentConnection, AgentConnectionAction::OPERATION_CREATE, 'createFile', $callProvenance);
        $agentConnectionOperation->approvalSummary = UnsafeNameCharacters::escapeUnsafeNameCharacters('Create file ' . $requestDto->name . ($requestDto->parentFolderId !== null ? ' in folder ' . $requestDto->parentFolderId : ''));
        $agentConnectionOperation->approvalContent = 'File: ' . $requestDto->name . "\n\n" . mb_substr($requestDto->text, 0, 5000);
        $agentConnectionOperation->stepArguments->fileName = $requestDto->name;
        $agentConnectionOperation->stepArguments->fileText = $requestDto->text;
        $agentConnectionOperation->stepArguments->parentFolderId = $requestDto->parentFolderId;
        $responseDto = $this->newResponse($agentConnection);
        $responseDto->sendResult = $this->getOperationsService()->runOutwardStep($agentConnectionOperation);
        $responseDto->note = $this->buildOwnerRequestOutcomeNote($agentConnectionOperation) ?? 'File created.';
        $this->addAccountUsedNote($responseDto, $agentConnectionOperation);
        return $responseDto;
    }

    /**
     * Moves a file or folder of a connected drive to the TRASH (restorable in the drive; never a hard delete). Takes
     * the reference findFiles answered (`external/<id>`). Needs the delete level and the owner's yes to the exact item.
     *
     * @example {"itemId": "external/412"}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_DELETE)]
    #[MCPToolEffect(MCPToolEffect::DELETE, isOutwardAction: true)]
    #[MCPToolSummary('Move an item of a connected drive to the trash; needs the delete level and the owner\'s yes.')]
    public function trashDriveItem(AgentConnectionDriveItemRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionDriveResultMcpResponseDto
    {
        $this->resolveItemReference($requestDto, $callProvenance);
        return $this->runDriveWrite($requestDto->connection, $requestDto->itemId, $callProvenance, 'trashDriveItem', AgentConnectionAction::OPERATION_DELETE, AgentConnectionStepArguments::forDriveStep(AgentConnectionDriveStepsService::STEP_TRASH), 'Move ' . $requestDto->itemId . ' to the trash', 'Move the item ' . $requestDto->itemId . ' to the trash of the drive.', 'Moved to the trash.');
    }

    /**
     * RENAMES a file or folder of a connected drive (the provider's own rename: same item, same folder, new name).
     * Takes the reference findFiles or listFiles answered (`external/<id>`) or the path. Needs the write level and the
     * owner's yes to the exact old and new name.
     *
     * @example {"itemId": "external/22", "newName": "Logo old.png"}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_UPDATE)]
    #[MCPToolEffect(MCPToolEffect::WRITE, isOutwardAction: true)]
    #[MCPToolSummary('Rename a file or folder of a connected drive; needs the write level and the owner\'s yes.')]
    public function renameFile(AgentConnectionItemRenameRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionDriveResultMcpResponseDto
    {
        $newName = trim($requestDto->newName);
        if ($newName === '' || mb_strlen($newName) > 255 || str_contains($newName, '/')) {
            throw new AgentConnectionRefusedException('newName is the new name of 1 to 255 characters, without a slash (moving into another folder is moveItem).');
        }
        $unsafeNameException = AgentConnectionUnsafeNameException::findForNewName($newName, 'newName refused: ');
        if ($unsafeNameException !== null) {
            throw $unsafeNameException;
        }
        $namedItem = $requestDto->itemId;
        $this->resolveItemReference($requestDto, $callProvenance);
        $stepArguments = AgentConnectionStepArguments::forDriveStep(AgentConnectionDriveStepsService::STEP_RENAME);
        $stepArguments->fileName = $newName;
        return $this->runDriveWrite($requestDto->connection, $requestDto->itemId, $callProvenance, 'renameFile', AgentConnectionAction::OPERATION_UPDATE, $stepArguments, 'Rename ' . $namedItem . ' to "' . $newName . '"', 'Rename the item ' . $namedItem . ' to "' . $newName . '" (same folder).', 'Renamed.');
    }

    /**
     * MOVES a file or folder of a connected drive into another folder of the SAME drive (inside its released roots).
     * Takes references or paths for both (`external/<id>`, `drivespaces/<name>/…`). Needs the write level and the
     * owner's yes to the item and the target folder; a released root is never moved, a folder never into itself.
     *
     * @example {"itemId": "external/22", "targetFolderId": "drivespaces/Vertrieb/Archiv"}
     */
    #[MCPTool]
    #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_UPDATE)]
    #[MCPToolEffect(MCPToolEffect::WRITE, isOutwardAction: true)]
    #[MCPToolSummary('Move a file or folder into another folder of the same connected drive; needs the write level and the owner\'s yes.')]
    public function moveItem(AgentConnectionItemMoveRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionDriveResultMcpResponseDto
    {
        $namedItem = $requestDto->itemId;
        $namedFolder = trim($requestDto->targetFolderId);
        if ($namedFolder === '') {
            throw new AgentConnectionRefusedException('targetFolderId names the folder the item moves into (external/<id> or drivespaces/<name>/…).');
        }
        $this->resolveItemReference($requestDto, $callProvenance);
        $itemConnection = trim((string)$requestDto->connection);
        $folderReference = AgentConnectionItemReference::of($namedFolder, $itemConnection !== '' ? $itemConnection : null);
        $this->resolveItemReference($folderReference, $callProvenance);
        $folderConnection = trim((string)$folderReference->connection);
        if ($itemConnection !== '' && $folderConnection !== '' && $folderConnection !== $itemConnection) {
            throw new AgentConnectionRefusedException(UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf('%s and %s lie in different connected drives: an item moves only inside its own drive (copy it with copyFiles instead).', $namedItem, $namedFolder)));
        }
        if ((string)$folderReference->itemId === $requestDto->itemId) {
            throw new AgentConnectionRefusedException('An item is not moved into itself.');
        }
        $stepArguments = AgentConnectionStepArguments::forDriveStep(AgentConnectionDriveStepsService::STEP_MOVE);
        $stepArguments->parentFolderId = (string)$folderReference->itemId;
        return $this->runDriveWrite($itemConnection !== '' ? $itemConnection : ($folderConnection !== '' ? $folderConnection : null), $requestDto->itemId, $callProvenance, 'moveItem', AgentConnectionAction::OPERATION_UPDATE, $stepArguments, 'Move ' . $namedItem . ' into ' . $namedFolder, 'Move the item ' . $namedItem . ' into the folder ' . $namedFolder . ' of the same drive.', 'Moved.');
    }

    /** @return string[] the folders of the connection and of the release it is reached through (both hold) */
    protected function findAllowedFolderIds(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance): array
    {
        $agentConnectionAccess = $this->getAgentConnectionsService()->getAccessOfAccount($agentConnection, $this->findActingAccountId($callProvenance), AgentConnectionReach::ofCall($callProvenance), static::CAPABILITY);
        $allowedFolderIds = $agentConnectionAccess?->getAllowedBoundaryValues($agentConnection, 'FOLDER');
        if ($allowedFolderIds === []) {
            throw new AgentConnectionRefusedException('No folder of this drive is released for this space.');
        }
        return $allowedFolderIds ?? [];
    }
}
