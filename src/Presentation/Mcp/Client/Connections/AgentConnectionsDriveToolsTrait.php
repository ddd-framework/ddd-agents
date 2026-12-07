<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections;

use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionDriveReach;
use DDD\Domain\AI\Libs\Connections\AgentConnectionRootedDriveCall;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\GoogleDocumentsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionDriveResultMcpResponseDto;

/**
 * The drive tools of a connection (Documents, Drive packages): the drive of a call, reads under the roots, writes
 * through the gate, and the item reference `findFiles` answered (`external/<id>`) taken in place of the provider's id.
 */
trait AgentConnectionsDriveToolsTrait
{
    /**
     * A reference of `findFiles` (`external/<id>`) as `itemId`: the provider's id and its connection go into the
     * request (the reference names the connection; a different `connection` argument yields to it). A plain provider
     * id without `connection` takes the connection of the one connected drive that knows it; known in several, the
     * call is refused with their references. Unknown, or with `connection`, it stays as it is. The prefix before a
     * provider id (`external/1AbC…`, written after a listing of the connection showed the id) is that bare id.
     *
     * @throws AgentConnectionRefusedException a reference no resolver knows; a provider id several connections hold
     */
    protected function resolveItemReference(object $requestDto, AgentToolCallProvenance $callProvenance): void
    {
        $itemId = trim((string)($requestDto->itemId ?? ''));
        if (ctype_digit($itemId)) {
            // the number of a reference without its prefix (a provider id is never digits only)
            $itemId = 'external/' . $itemId;
        }
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
        // `external/<provider id>`: the reference prefix before a provider id the agent saw in a listing is that bare id
        $providerItemIdBehindPrefix = $agentDriveStoresService->findProviderItemIdBehindReferencePrefix($itemId);
        if ($providerItemIdBehindPrefix !== null) {
            $itemId = $providerItemIdBehindPrefix;
            $requestDto->itemId = $providerItemIdBehindPrefix;
        }
        if (!preg_match('#^[a-z][a-z0-9_-]*/\d+$#i', $itemId) && !str_starts_with($itemId, AgentDriveMount::MOUNTED_SPACES_FOLDER . '/')) {
            $this->resolveConnectionOfProviderItem($requestDto, $itemId, $agentDriveStoresService, $callProvenance);
            return;
        }
        $agentConnectionItemReference = $agentDriveStoresService->resolveConnectionItemReference($itemId, $callProvenance);
        if ($agentConnectionItemReference === null) {
            throw new AgentConnectionRefusedException(sprintf('"%s" names no item of a connected drive: pass the reference findFiles answered (external/<id>) or the path of a connected drive (drivespaces/<name>/…).', $itemId));
        }
        $requestDto->itemId = $agentConnectionItemReference->providerItemId;
        $requestDto->connection = (string)$agentConnectionItemReference->agentConnectionId;
    }

    /**
     * A bare provider id (`sheet-pipeline`, `1ShE…`) without `connection`: the connection of the one connected drive of
     * the call that knows it. Several know it: refused, naming each reference. None knows it: left to the connection
     * choice (the default, or the only one).
     *
     * @throws AgentConnectionRefusedException the provider id is known in several connections
     */
    protected function resolveConnectionOfProviderItem(object $requestDto, string $providerItemId, AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance): void
    {
        if ($providerItemId === '' || trim((string)($requestDto->connection ?? '')) !== '') {
            return;
        }
        $agentConnectionItemReferences = $agentDriveStoresService->findConnectionItemsOfProviderItem($providerItemId, $callProvenance);
        if ($agentConnectionItemReferences->countConnections() > 1) {
            throw new AgentConnectionRefusedException(sprintf('"%s" is in several connected drives; pass the reference of the one you mean as itemId: %s.', $providerItemId, $agentConnectionItemReferences->describeReferences()));
        }
        $agentConnectionItemReference = $agentConnectionItemReferences->first();
        if ($agentConnectionItemReference !== null) {
            $requestDto->connection = (string)$agentConnectionItemReference->agentConnectionId;
        }
    }

    protected function runDriveWrite(?string $connectionReference, string $itemId, AgentToolCallProvenance $callProvenance, string $toolName, string $operation, AgentConnectionStepArguments $stepArguments, string $approvalSummary, string $approvalContent, string $note): AgentConnectionDriveResultMcpResponseDto
    {
        $driveReach = $this->resolveDrive($callProvenance, $connectionReference);
        $agentConnection = $driveReach->agentConnection;
        $agentConnectionAccess = $driveReach->agentConnectionAccess;
        $driveAdapter = $driveReach->driveAdapter;
        // the item is checked now (to ask about the right thing) and again when the step runs
        $this->getDriveScopeService()->requireItemInsideRoots($driveAdapter, $agentConnection, $agentConnectionAccess, $itemId);
        $agentConnectionOperation = $this->createOperation($agentConnection, $operation, $toolName, $callProvenance);
        $stepArguments->itemId = $itemId;
        $agentConnectionOperation->stepArguments = $stepArguments;
        // names and paths of the summary are shown escaped: a clean summary stays byte-identical
        $agentConnectionOperation->approvalSummary = UnsafeNameCharacters::escapeUnsafeNameCharacters($approvalSummary . ' (' . $agentConnection->getLabel() . ')');
        $agentConnectionOperation->approvalContent = $approvalContent;
        $responseDto = $this->newDriveResponse($agentConnection);
        $responseDto->sendResult = $this->getOperationsService()->runOutwardStep($agentConnectionOperation);
        $responseDto->note = $note;
        return $responseDto;
    }

    /** @param array<int, mixed> $arguments */
    protected function runDriveRead(AgentConnection $agentConnection, AgentConnectionAccess $agentConnectionAccess, DriveAgentConnectionAdapter $driveAdapter, AgentToolCallProvenance $callProvenance, string $toolName, string $operation, ?string $itemId, object $callTarget, string $methodName, array $arguments): mixed
    {
        $agentConnectionOperation = $this->createOperation($agentConnection, $operation, $toolName, $callProvenance);
        return $this->getOperationsService()->runRead(
            $agentConnectionOperation,
            new AgentConnectionRootedDriveCall($this->getDriveScopeService(), $driveAdapter, $agentConnection, $agentConnectionAccess, $itemId, $callTarget, $methodName, $arguments),
            (string)$itemId
        );
    }

    /** @throws AgentConnectionRefusedException */
    protected function resolveDrive(AgentToolCallProvenance $callProvenance, ?string $connectionReference): AgentConnectionDriveReach
    {
        $agentConnection = $this->resolveConnection($callProvenance, $connectionReference);
        $agentConnectionAccess = $this->getAgentConnectionsService()->getAccessOfAccount($agentConnection, $this->findActingAccountId($callProvenance), AgentConnectionReach::ofCall($callProvenance), static::CAPABILITY);
        if ($agentConnectionAccess === null) {
            // the space and level gates first: a shared space refuses with its reason and the owner's button
            $this->requireConnectionGatesBeforeBoundary($agentConnection, $callProvenance);
            throw new AgentConnectionRefusedException(UnsafeNameCharacters::escapeUnsafeNameCharacters("The connection \"{$agentConnection->getLabel()}\" is not released for this account here."));
        }
        /** @var DriveAgentConnectionAdapter $driveAdapter */
        $driveAdapter = $this->getCapabilityAdapter($agentConnection, DriveAgentConnectionAdapter::class);
        /** @var GoogleDocumentsAgentConnectionAdapter $documentsAdapter */
        $documentsAdapter = $this->getCapabilityAdapter($agentConnection, GoogleDocumentsAgentConnectionAdapter::class);
        return new AgentConnectionDriveReach($agentConnection, $agentConnectionAccess, $driveAdapter, $documentsAdapter, $callProvenance);
    }

    protected function newDriveResponse(AgentConnection $agentConnection): AgentConnectionDriveResultMcpResponseDto
    {
        $responseDto = new AgentConnectionDriveResultMcpResponseDto();
        $responseDto->connection = $agentConnection->getLabel();
        $responseDto->connectionId = (int)$agentConnection->id;
        return $responseDto;
    }

    protected function getDriveScopeService(): AgentConnectionDriveScopeService
    {
        /** @var AgentConnectionDriveScopeService $agentConnectionDriveScopeService */
        $agentConnectionDriveScopeService = DDDService::instance()->getService(AgentConnectionDriveScopeService::class);
        return $agentConnectionDriveScopeService;
    }
}
