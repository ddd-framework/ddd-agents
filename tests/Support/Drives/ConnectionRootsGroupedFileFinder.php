<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Drives;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResults;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use DDD\Domain\AI\Services\Drives\AgentDriveGroupedFileFinder;

/**
 * A finder of the store `connected` over the folder roots of ONE connection (the mount's space key is the root's
 * provider id): the first pages of its roots as one search over the connection
 * ({@see AgentConnectionDriveScopeService::searchInsideRootsOfConnection()}), a continued page per root
 */
class ConnectionRootsGroupedFileFinder implements AgentDriveGroupedFileFinder
{
    public int $groupedSearchCount = 0;

    public function __construct(
        public AgentConnectionDriveScopeService $agentConnectionDriveScopeService,
        public DriveAgentConnectionAdapter $driveAgentConnectionAdapter,
        public AgentConnection $agentConnection
    ) {
    }

    public function getStoreName(): string
    {
        return 'connected';
    }

    public function searchesMount(AgentDriveMount $agentDriveMount): bool
    {
        return true;
    }

    public function findGroupKeyOfMount(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): ?string
    {
        return 'connection-' . $this->agentConnection->id;
    }

    public function findFilesInMounts(AgentToolCallProvenance $callProvenance, AgentDriveMounts $agentDriveMounts, AgentDriveFindRequest $agentDriveFindRequest): AgentDriveFindResults
    {
        $this->groupedSearchCount++;
        $rootItemIds = array_map(static fn (AgentDriveMount $agentDriveMount): string => $agentDriveMount->spaceKey, array_values($agentDriveMounts->getElements()));
        $deadlineBefore = $this->agentConnectionDriveScopeService->setSearchDeadlineHr($agentDriveFindRequest->searchDeadlineHr);
        try {
            $rootSearches = $this->agentConnectionDriveScopeService->searchInsideRootsOfConnection($this->driveAgentConnectionAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), $agentDriveFindRequest->query, $agentDriveFindRequest->limit, $rootItemIds);
        } finally {
            $this->agentConnectionDriveScopeService->setSearchDeadlineHr($deadlineBefore);
        }
        $agentDriveFindResults = new AgentDriveFindResults();
        foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
            $agentDriveFindResult = $this->buildResult($agentDriveMount, $rootSearches->findByRootItemId($agentDriveMount->spaceKey)->driveItems);
            $agentDriveFindResults->add($agentDriveFindResult);
        }
        return $agentDriveFindResults;
    }

    public function findFiles(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): AgentDriveFindResult
    {
        $deadlineBefore = $this->agentConnectionDriveScopeService->setSearchDeadlineHr($agentDriveFindRequest->searchDeadlineHr);
        try {
            $foundItems = $this->agentConnectionDriveScopeService->searchInsideRoots($this->driveAgentConnectionAdapter, $this->agentConnection, AgentConnectionAccess::asOwner(), $agentDriveFindRequest->query, $agentDriveFindRequest->limit, $agentDriveFindRequest->continuation, $agentDriveMount->spaceKey);
        } finally {
            $this->agentConnectionDriveScopeService->setSearchDeadlineHr($deadlineBefore);
        }
        return $this->buildResult($agentDriveMount, $foundItems);
    }

    protected function buildResult(AgentDriveMount $agentDriveMount, AgentConnectionDriveItems $foundItems): AgentDriveFindResult
    {
        $agentDriveFindResult = new AgentDriveFindResult();
        $agentDriveFindResult->agentDriveMount = $agentDriveMount;
        $agentDriveFindResult->placeLine = 'Google Drive ' . $agentDriveMount->spaceKey;
        foreach ($foundItems->getElements() as $foundItem) {
            $agentDriveFile = new AgentDriveFile();
            $agentDriveFile->storeName = 'connected';
            $agentDriveFile->path = rtrim($agentDriveMount->getPathPrefix(), '/') . '/' . $foundItem->name;
            $agentDriveFile->reference = 'external/' . $foundItem->itemId;
            $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
        }
        $agentDriveFindResult->isCutByDeadline = $foundItems->isCutByDeadline;
        $agentDriveFindResult->continuation = $foundItems->nextPageToken;
        return $agentDriveFindResult;
    }
}
