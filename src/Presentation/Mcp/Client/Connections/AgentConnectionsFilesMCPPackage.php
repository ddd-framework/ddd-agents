<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections;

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
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;

/**
 * The file actions of a connected drive that no base tool covers (skill `Agent.Connections.Files`, package id
 * `agent.connections.files`): create a text file and move an item to the trash, each with approval. Finding,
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

    public static ?string $description = 'A connected drive inside its released roots: create a text file or move an item to the trash, each with approval.';

    /**
     * CREATES a text file in a released folder. Show the owner name, folder and text and get a yes first.
     *
     * @example {"name": "Kickoff.txt", "text": "Start on 1 April", "parentFolderId": "drivespaces/Sales"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE, identicalRepeatDoesNewWork: true, isOutwardAction: true)]
    #[MCPToolSummary('Create a text file in a released folder of a connected drive; needs the owner\'s yes.')]
    public function createFile(AgentConnectionFileCreateRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionResultMcpResponseDto
    {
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
        $agentConnectionOperation->approvalSummary = 'Create file ' . $requestDto->name . ($requestDto->parentFolderId !== null ? ' in folder ' . $requestDto->parentFolderId : '');
        $agentConnectionOperation->approvalContent = 'File: ' . $requestDto->name . "\n\n" . mb_substr($requestDto->text, 0, 5000);
        $agentConnectionOperation->stepArguments->fileName = $requestDto->name;
        $agentConnectionOperation->stepArguments->fileText = $requestDto->text;
        $agentConnectionOperation->stepArguments->parentFolderId = $requestDto->parentFolderId;
        $responseDto = $this->newResponse($agentConnection);
        $responseDto->sendResult = $this->getOperationsService()->runOutwardStep($agentConnectionOperation);
        $responseDto->note = 'File created.';
        return $responseDto;
    }

    /**
     * Moves a file or folder of a connected drive to the TRASH (restorable in the drive; never a hard delete). Takes
     * the reference findFiles answered (`external/<id>`). Needs the delete level and the owner's yes to the exact item.
     *
     * @example {"itemId": "external/412"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::DELETE, isOutwardAction: true)]
    #[MCPToolSummary('Move an item of a connected drive to the trash; needs the delete level and the owner\'s yes.')]
    public function trashDriveItem(AgentConnectionDriveItemRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionDriveResultMcpResponseDto
    {
        $this->resolveItemReference($requestDto, $callProvenance);
        return $this->runDriveWrite($requestDto->connection, $requestDto->itemId, $callProvenance, 'trashDriveItem', AgentConnectionAction::OPERATION_DELETE, AgentConnectionStepArguments::forDriveStep(AgentConnectionDriveStepsService::STEP_TRASH), 'Move ' . $requestDto->itemId . ' to the trash', 'Move the item ' . $requestDto->itemId . ' to the trash of the drive.', 'Moved to the trash.');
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
