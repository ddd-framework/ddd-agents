<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveChanges;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveDownload;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent;

/**
 * Capability FILES as a drive behind the CloudDrive EXTERNAL space: the folder tree, the
 * change feed, bytes and renditions, trash and sharing. The adapter knows no roots: the roots are enforced by
 * {@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService} on every call, for every release way.
 * Every call uses the connection's own token.
 */
interface DriveAgentConnectionAdapter
{
    public function getDriveItem(string $itemId): AgentConnectionDriveItem;

    public function listFolderChildren(string $folderId, ?string $pageToken, int $pageSize): AgentConnectionDriveItems;

    /** Full-text and name search over the token's corpus; the caller filters by roots and pages on */
    public function searchDriveItems(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems;

    /** Items others shared with the token's identity directly (candidates of unassigned roots) */
    public function listSharedWithMe(?string $pageToken, int $pageSize): AgentConnectionDriveItems;

    public function getChangesStartToken(?string $sharedDriveId): string;

    public function listChanges(string $pageToken, ?string $sharedDriveId): AgentConnectionDriveChanges;

    /**
     * The bytes of a binary (download) or a rendition of a native document (`$exportMimeType`, e.g. application/pdf,
     * text/csv); at most `$maximumBytes`, refused above.
     */
    public function downloadDriveItem(string $itemId, ?string $exportMimeType, int $maximumBytes): AgentConnectionDriveDownload;

    /** Moves to the trash (never a hard delete) */
    public function trashDriveItem(string $itemId): AgentConnectionSendResult;

    /** Release to the agent's identity: shares an item with an address at a role (reader, commenter, writer, fileOrganizer) */
    public function shareDriveItem(string $itemId, string $emailAddress, string $role): AgentConnectionSendResult;

    /** Takes a share back (the release is revoked) */
    public function unshareDriveItem(string $itemId, string $permissionId): AgentConnectionSendResult;

    /** Pins a binary revision (`keepForever`, max 200 per file) for our snapshots */
    public function keepRevisionForever(string $itemId, string $revisionId): void;

    /** Uploads a new revision of a binary file, refused when the head revision is not `$expectedHeadRevisionId` */
    public function uploadNewRevision(string $itemId, string $content, string $contentType, string $expectedHeadRevisionId): AgentConnectionSendResult;

    /** Creates a folder in `$parentFolderId`; answers it */
    public function createDriveFolder(string $parentFolderId, string $name): AgentConnectionDriveItem;

    /** Uploads a new binary file into `$parentFolderId` from a stream (resumable, in chunks; never the whole file as one string) */
    public function uploadNewDriveFile(string $parentFolderId, string $name, AgentConnectionStepContent $stepContent): AgentConnectionDriveItem;

    /**
     * Replaces the content of a binary file from a stream (a new head revision), refused when the head revision is not
     * `$expectedHeadRevisionId`
     */
    public function replaceDriveFileContent(string $itemId, AgentConnectionStepContent $stepContent, string $expectedHeadRevisionId): AgentConnectionDriveItem;

    /** Creates an empty native document; `$kind` is AgentConnectionDriveItem::KIND_GOOGLE_DOC, KIND_GOOGLE_SHEET or KIND_GOOGLE_SLIDES */
    public function createNativeDocument(string $parentFolderId, string $name, string $kind): AgentConnectionDriveItem;

    /** Moves an item into `$newParentFolderId` (its other parents are removed) */
    public function moveDriveItem(string $itemId, string $newParentFolderId): AgentConnectionDriveItem;

    public function renameDriveItem(string $itemId, string $newName): AgentConnectionDriveItem;

    /** {@see searchDriveItems()} over ONE shared drive (the provider searches only that drive) */
    public function searchDriveItemsInSharedDrive(string $sharedDriveId, string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems;

    /**
     * The folders and shared drives whose name matches, across My Drive and every shared drive, for a person who picks
     * roots with the connection's own token (the manager's view: never the agent's, no roots apply). A shared drive is
     * a folder item whose `itemId` is its `driveId`; the matching shared drives come on the first page.
     */
    public function searchDriveFolders(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems;

    /**
     * The shared drives the connection's account is a member of, by name (A to Z), for a person who picks roots with
     * the connection's own token (the manager's view: never the agent's, no roots apply). Each is a folder item whose
     * `itemId` is its `driveId`, with the drive's own capabilities (`canManageMembers`, `canShare`). `$pageSize` is at
     * most 100; `nextPageToken` continues. An account without shared drives answers an empty list.
     */
    public function listSharedDrives(?string $pageToken, int $pageSize): AgentConnectionDriveItems;

    /**
     * {@see searchDriveFolders()} with the one filter set of drive searches; only the filters of
     * {@see getSupportedDriveFolderSearchFilters()} are applied, any other given one is refused. Shared drives come
     * only while no date, folder or size filter is set (they carry none of them).
     *
     * @throws \DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException
     */
    public function searchDriveFoldersWithFilters(string $query, ?string $pageToken, int $pageSize, \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters): AgentConnectionDriveItems;

    /**
     * The filter names ({@see \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::FILTERS}) the
     * folder search of the root picker applies.
     *
     * @return string[]
     */
    public function getSupportedDriveFolderSearchFilters(): array;

    /**
     * The item search (words in name or full text, optional when a filter is set) with the one filter set, over the
     * whole corpus or one shared drive; the roots are applied by the caller. Only the filters of
     * {@see getSupportedDriveItemSearchFilters()} are applied, any other given one is refused.
     *
     * @throws \DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException
     */
    public function searchDriveItemsWithFilters(string $query, ?string $pageToken, int $pageSize, \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters, ?string $sharedDriveId = null): AgentConnectionDriveItems;

    /** @return string[] the filter names the item search applies */
    public function getSupportedDriveItemSearchFilters(): array;
}
