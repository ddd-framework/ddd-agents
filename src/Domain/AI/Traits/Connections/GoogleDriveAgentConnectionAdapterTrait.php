<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Traits\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDocumentEditRequests;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDocumentRead;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveChanges;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveComments;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveDownload;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSheetRange;
use DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent;
use DDD\Domain\AI\Libs\Connections\Google\GoogleDriveWorkspaceClient;
use DDD\Domain\AI\Services\Drives\AgentDriveParallelSearchesService;
use DDD\Infrastructure\Services\DDDService;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Utils as GuzzleUtils;

/**
 * The drive and native-document side of the Google adapter ({@see \DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter},
 * {@see \DDD\Domain\AI\Services\Connections\Adapters\GoogleDocumentsAgentConnectionAdapter}): every call goes through
 * {@see GoogleDriveWorkspaceClient} on the HTTP client the connection's token authorizes. The using class provides
 * `getAuthorizedClient()` (a refreshed `Google\Client`).
 */
trait GoogleDriveAgentConnectionAdapterTrait
{
    protected ?GoogleDriveWorkspaceClient $driveWorkspaceClient = null;

    protected function getDriveWorkspaceClient(): GoogleDriveWorkspaceClient
    {
        return $this->driveWorkspaceClient ??= new GoogleDriveWorkspaceClient($this->withParallelSearchTransport($this->getAuthorizedClient()->authorize()));
    }

    /**
     * The authorized client with the transport of the parallel searches: a request made inside a search fiber of
     * {@see AgentDriveParallelSearchesService} goes out in that run's Argus round (side by side with the other roots),
     * every other request the usual way. The OAuth middleware stays (the token is fresh before the first request:
     * `getAuthorizedClient()` refreshes it when due).
     */
    protected function withParallelSearchTransport(ClientInterface $httpClient): ClientInterface
    {
        $handlerStack = $httpClient instanceof GuzzleClient ? $httpClient->getConfig('handler') : null;
        if ($handlerStack instanceof HandlerStack) {
            /** @var AgentDriveParallelSearchesService $agentDriveParallelSearchesService */
            $agentDriveParallelSearchesService = DDDService::instance()->getService(AgentDriveParallelSearchesService::class);
            $handlerStack->setHandler($agentDriveParallelSearchesService->buildFiberAwareHandler(GuzzleUtils::chooseHandler()));
        }
        return $httpClient;
    }

    public function getDriveItem(string $itemId): AgentConnectionDriveItem
    {
        return $this->getDriveWorkspaceClient()->getDriveItem($itemId);
    }

    public function listFolderChildren(string $folderId, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        return $this->getDriveWorkspaceClient()->listFolderChildren($folderId, $pageToken, $pageSize);
    }

    public function searchDriveItems(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        return $this->getDriveWorkspaceClient()->searchDriveItems($query, $pageToken, $pageSize);
    }

    public function listSharedWithMe(?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        return $this->getDriveWorkspaceClient()->listSharedWithMe($pageToken, $pageSize);
    }

    public function getChangesStartToken(?string $sharedDriveId): string
    {
        return $this->getDriveWorkspaceClient()->getChangesStartToken($sharedDriveId);
    }

    public function listChanges(string $pageToken, ?string $sharedDriveId): AgentConnectionDriveChanges
    {
        return $this->getDriveWorkspaceClient()->listChanges($pageToken, $sharedDriveId);
    }

    public function downloadDriveItem(string $itemId, ?string $exportMimeType, int $maximumBytes): AgentConnectionDriveDownload
    {
        return $this->getDriveWorkspaceClient()->downloadDriveItem($itemId, $exportMimeType, $maximumBytes);
    }

    public function trashDriveItem(string $itemId): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->trashDriveItem($itemId);
    }

    public function shareDriveItem(string $itemId, string $emailAddress, string $role): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->shareDriveItem($itemId, $emailAddress, $role);
    }

    public function unshareDriveItem(string $itemId, string $permissionId): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->unshareDriveItem($itemId, $permissionId);
    }

    public function keepRevisionForever(string $itemId, string $revisionId): void
    {
        $this->getDriveWorkspaceClient()->keepRevisionForever($itemId, $revisionId);
    }

    public function uploadNewRevision(string $itemId, string $content, string $contentType, string $expectedHeadRevisionId): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->uploadNewRevision($itemId, $content, $contentType, $expectedHeadRevisionId);
    }

    public function createDriveFolder(string $parentFolderId, string $name): AgentConnectionDriveItem
    {
        return $this->getDriveWorkspaceClient()->createDriveFolder($parentFolderId, $name);
    }

    public function uploadNewDriveFile(string $parentFolderId, string $name, AgentConnectionStepContent $stepContent): AgentConnectionDriveItem
    {
        return $this->getDriveWorkspaceClient()->uploadNewDriveFile($parentFolderId, $name, $stepContent);
    }

    public function replaceDriveFileContent(string $itemId, AgentConnectionStepContent $stepContent, string $expectedHeadRevisionId): AgentConnectionDriveItem
    {
        return $this->getDriveWorkspaceClient()->replaceDriveFileContent($itemId, $stepContent, $expectedHeadRevisionId);
    }

    public function createNativeDocument(string $parentFolderId, string $name, string $kind): AgentConnectionDriveItem
    {
        return $this->getDriveWorkspaceClient()->createNativeDocument($parentFolderId, $name, $kind);
    }

    public function moveDriveItem(string $itemId, string $newParentFolderId): AgentConnectionDriveItem
    {
        return $this->getDriveWorkspaceClient()->moveDriveItem($itemId, $newParentFolderId);
    }

    public function copyDriveItem(string $itemId, string $parentFolderId, string $name): AgentConnectionDriveItem
    {
        return $this->getDriveWorkspaceClient()->copyDriveItem($itemId, $parentFolderId, $name);
    }

    public function renameDriveItem(string $itemId, string $newName): AgentConnectionDriveItem
    {
        return $this->getDriveWorkspaceClient()->renameDriveItem($itemId, $newName);
    }

    public function searchDriveItemsInSharedDrive(string $sharedDriveId, string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        return $this->getDriveWorkspaceClient()->searchDriveItemsInSharedDrive($sharedDriveId, $query, $pageToken, $pageSize);
    }

    /** {@see \DDD\Domain\AI\Services\Connections\Adapters\MyDriveSearchingDriveAgentConnectionAdapter::searchDriveItemsInMyDrive()} */
    public function searchDriveItemsInMyDrive(string $query, ?string $pageToken, int $pageSize, ?\DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters = null): AgentConnectionDriveItems
    {
        if ($searchFilters !== null && !$searchFilters->isEmpty()) {
            $searchFilters->requireSupported($this->getSupportedDriveItemSearchFilters());
        }
        return $this->getDriveWorkspaceClient()->searchDriveItemsInMyDrive($query, $pageToken, $pageSize, $searchFilters);
    }

    public function searchDriveFolders(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        return $this->getDriveWorkspaceClient()->searchDriveFolders($query, $pageToken, $pageSize);
    }

    public function readGoogleDoc(string $documentId, int $maximumCharacters): AgentConnectionDocumentRead
    {
        return $this->getDriveWorkspaceClient()->readGoogleDoc($documentId, $maximumCharacters);
    }

    public function editGoogleDoc(AgentConnectionDocumentEditRequests $documentEditRequests): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->editGoogleDoc($documentEditRequests);
    }

    public function describeSpreadsheet(string $spreadsheetId): AgentConnectionDocumentRead
    {
        return $this->getDriveWorkspaceClient()->describeSpreadsheet($spreadsheetId);
    }

    public function readSheetRange(string $spreadsheetId, string $range): AgentConnectionSheetRange
    {
        return $this->getDriveWorkspaceClient()->readSheetRange($spreadsheetId, $range);
    }

    public function updateSheetRange(string $spreadsheetId, AgentConnectionSheetRange $sheetRange): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->updateSheetRange($spreadsheetId, $sheetRange);
    }

    public function appendSheetRows(string $spreadsheetId, AgentConnectionSheetRange $sheetRange): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->appendSheetRows($spreadsheetId, $sheetRange);
    }

    public function readSlides(string $presentationId, int $maximumCharacters): AgentConnectionDocumentRead
    {
        return $this->getDriveWorkspaceClient()->readSlides($presentationId, $maximumCharacters);
    }

    public function editSlides(AgentConnectionDocumentEditRequests $documentEditRequests): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->editSlides($documentEditRequests);
    }

    public function listComments(string $itemId, bool $includeResolved): AgentConnectionDriveComments
    {
        return $this->getDriveWorkspaceClient()->listComments($itemId, $includeResolved);
    }

    public function createComment(string $itemId, string $content, ?string $quotedText): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->createComment($itemId, $content, $quotedText);
    }

    public function replyToComment(string $itemId, string $commentId, string $content): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->replyToComment($itemId, $commentId, $content);
    }

    public function resolveComment(string $itemId, string $commentId): AgentConnectionSendResult
    {
        return $this->getDriveWorkspaceClient()->resolveComment($itemId, $commentId);
    }

    public function listSharedDrives(?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        return $this->getDriveWorkspaceClient()->listSharedDrives($pageToken, $pageSize);
    }

    public function searchDriveFoldersWithFilters(string $query, ?string $pageToken, int $pageSize, \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters): AgentConnectionDriveItems
    {
        $searchFilters->requireSupported($this->getSupportedDriveFolderSearchFilters());
        if ($searchFilters->isEmpty()) {
            return $this->searchDriveFolders($query, $pageToken, $pageSize);
        }
        return $this->getDriveWorkspaceClient()->searchDriveFoldersWithFilters($query, $pageToken, $pageSize, $searchFilters);
    }

    /** @return string[] */
    public function getSupportedDriveFolderSearchFilters(): array
    {
        return \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::FOLDER_SEARCH_FILTERS;
    }

    public function searchDriveItemsWithFilters(string $query, ?string $pageToken, int $pageSize, \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters, ?string $sharedDriveId = null): AgentConnectionDriveItems
    {
        $searchFilters->requireSupported($this->getSupportedDriveItemSearchFilters());
        return $this->getDriveWorkspaceClient()->searchDriveItemsWithFilters($query, $pageToken, $pageSize, $searchFilters, $sharedDriveId);
    }

    /** @return string[] */
    public function getSupportedDriveItemSearchFilters(): array
    {
        return \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::ITEM_SEARCH_FILTERS;
    }
}
