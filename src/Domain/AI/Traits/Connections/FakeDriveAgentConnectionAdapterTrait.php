<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Traits\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDocumentEditRequests;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDocumentRead;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveChanges;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveComment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveComments;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveDownload;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSheetRange;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\Documents\GoogleDocumentStructuredReader;
use DDD\Domain\AI\Libs\Connections\Google\GoogleDriveWorkspaceClient;

/**
 * The drive and native documents of the fake adapter. The fixture key `drive` holds:
 * - `items`: provider file JSON (`id`, `name`, `mimeType`, `parents`, `headRevisionId` or `version`, `capabilities`,
 *   plus `content` for bytes);
 * - `documents`: Docs/Slides JSON by id; `sheets`: by id, `ranges` => rows; `comments`: by item id;
 * - `changes`: the pages of the change feed by page token.
 * Every write is recorded (`FILES:<step>`) and bumps the item's revision, so a stale write is refused like the provider
 * would.
 */
trait FakeDriveAgentConnectionAdapterTrait
{
    /** @return array<string, mixed> */
    protected static function driveWorld(): array
    {
        return (array)(static::world()['drive'] ?? []);
    }

    /** @return array<string, mixed> */
    protected function requireDriveItemJson(string $itemId): array
    {
        foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
            if ((string)($itemJson['id'] ?? '') === $itemId) {
                return (array)$itemJson;
            }
        }
        throw AgentConnectionRefusedException::withProviderStatus("No drive item $itemId.", 404);
    }

    protected function bumpDriveRevision(string $itemId): void
    {
        foreach ((array)(static::$world['drive']['items'] ?? []) as $itemIndex => $itemJson) {
            if ((string)($itemJson['id'] ?? '') !== $itemId) {
                continue;
            }
            $currentRevision = (string)($itemJson['headRevisionId'] ?? $itemJson['version'] ?? '0');
            $nextRevision = (string)((int)$currentRevision + 1);
            static::$world['drive']['items'][$itemIndex][isset($itemJson['headRevisionId']) ? 'headRevisionId' : 'version'] = $nextRevision;
            if (isset(static::$world['drive']['documents'][$itemId])) {
                static::$world['drive']['documents'][$itemId]['revisionId'] = $nextRevision;
            }
        }
    }

    protected function requireCurrentRevision(string $itemId, string $requiredRevisionId): void
    {
        $currentRevision = GoogleDriveWorkspaceClient::toDriveItem($this->requireDriveItemJson($itemId))->getRevisionKey();
        if ($currentRevision !== $requiredRevisionId) {
            throw AgentConnectionRefusedException::withProviderStatus(sprintf('The drive provider refused (400): the document changed since revision %s (now %s).', $requiredRevisionId, $currentRevision), 400);
        }
    }

    /**
     * Like the provider, the alias `root` reads the top folder of the own drive: with `myDriveItemId` in the drive
     * world, the item of that id (its real id, as Google answers it); without it, an item whose id is `root`.
     */
    public function getDriveItem(string $itemId): AgentConnectionDriveItem
    {
        $myDriveItemId = (string)(static::driveWorld()['myDriveItemId'] ?? '');
        if ($itemId === 'root' && $myDriveItemId !== '') {
            $itemId = $myDriveItemId;
        }
        return GoogleDriveWorkspaceClient::toDriveItem($this->requireDriveItemJson($itemId));
    }

    public function listFolderChildren(string $folderId, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
            if (in_array($folderId, (array)($itemJson['parents'] ?? []), true) && empty($itemJson['trashed'])) {
                $driveItem = GoogleDriveWorkspaceClient::toDriveItem((array)$itemJson);
                $driveItems->add($driveItem);
            }
        }
        return $driveItems;
    }

    /**
     * Whether an item of the FAKE world matches the words of a search like the provider's full text: every word in the
     * name or the text (`fullText` when the item carries one, e.g. the text of a PDF; else its `content`), each at the
     * start of a word ("6" does not find "Offer 16").
     *
     * @param array<string, mixed> $itemJson
     */
    protected static function matchesFakeSearch(array $itemJson, string $query): bool
    {
        $haystack = mb_strtolower((string)($itemJson['name'] ?? '') . ' ' . (string)($itemJson['fullText'] ?? $itemJson['content'] ?? ''));
        foreach (preg_split('/\s+/u', mb_strtolower(trim($query))) ?: [] as $word) {
            if ($word !== '' && preg_match('/(^|[^\p{L}\p{N}])' . preg_quote($word, '/') . '/u', $haystack) !== 1) {
                return false;
            }
        }
        return true;
    }

    public function searchDriveItems(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
            if (empty($itemJson['trashed']) && static::matchesFakeSearch((array)$itemJson, $query)) {
                $driveItem = GoogleDriveWorkspaceClient::toDriveItem((array)$itemJson);
                $driveItems->add($driveItem);
            }
        }
        return $driveItems;
    }

    public function listSharedWithMe(?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
            if (!empty($itemJson['sharedWithMe']) && empty($itemJson['trashed'])) {
                $driveItem = GoogleDriveWorkspaceClient::toDriveItem((array)$itemJson);
                $driveItems->add($driveItem);
            }
        }
        return $driveItems;
    }

    public function getChangesStartToken(?string $sharedDriveId): string
    {
        return (string)(static::driveWorld()['startPageToken'] ?? '1');
    }

    public function listChanges(string $pageToken, ?string $sharedDriveId): AgentConnectionDriveChanges
    {
        $driveChanges = AgentConnectionDriveChanges::newInstance();
        $pageJson = (array)(static::driveWorld()['changes'][$pageToken] ?? []);
        foreach ((array)($pageJson['changed'] ?? []) as $itemJson) {
            $driveItem = GoogleDriveWorkspaceClient::toDriveItem((array)$itemJson);
            $driveChanges->changedItems->add($driveItem);
        }
        $driveChanges->removedItemIds = array_values(array_map('strval', (array)($pageJson['removed'] ?? [])));
        $driveChanges->newStartPageToken = (string)($pageJson['newStartPageToken'] ?? $pageToken);
        return $driveChanges;
    }

    public function downloadDriveItem(string $itemId, ?string $exportMimeType, int $maximumBytes): AgentConnectionDriveDownload
    {
        $itemJson = $this->requireDriveItemJson($itemId);
        $driveItem = GoogleDriveWorkspaceClient::toDriveItem($itemJson);
        $content = (string)($itemJson['content'] ?? '');
        if (strlen($content) > $maximumBytes) {
            throw new AgentConnectionRefusedException(sprintf('"%s" is larger than %d MB.', $driveItem->name, intdiv($maximumBytes, 1048576)));
        }
        $driveDownload = AgentConnectionDriveDownload::newInstance();
        $driveDownload->itemId = $itemId;
        $driveDownload->revisionKey = $driveItem->getRevisionKey();
        $driveDownload->fileName = $driveItem->name;
        $driveDownload->contentType = $driveItem->isNativeDocument() ? (string)($exportMimeType ?? 'application/pdf') : $driveItem->mimeType;
        $driveDownload->content = $content;
        // an item marked `revisionMovesOnDownload` is changed by someone else right after each read (eval: a blind write is refused)
        if (!empty($itemJson['revisionMovesOnDownload'])) {
            $this->bumpDriveRevision($itemId);
        }
        return $driveDownload;
    }

    public function trashDriveItem(string $itemId): AgentConnectionSendResult
    {
        $this->requireDriveItemJson($itemId);
        foreach ((array)(static::$world['drive']['items'] ?? []) as $itemIndex => $itemJson) {
            if ((string)($itemJson['id'] ?? '') === $itemId) {
                static::$world['drive']['items'][$itemIndex]['trashed'] = true;
            }
        }
        return $this->recordStep('FILES:TRASH', ['itemId' => $itemId], 'trash-');
    }

    public function shareDriveItem(string $itemId, string $emailAddress, string $role): AgentConnectionSendResult
    {
        $this->requireDriveItemJson($itemId);
        return $this->recordStep('FILES:SHARE', ['itemId' => $itemId, 'emailAddress' => $emailAddress, 'role' => $role], 'permission-');
    }

    public function unshareDriveItem(string $itemId, string $permissionId): AgentConnectionSendResult
    {
        return $this->recordStep('FILES:UNSHARE', ['itemId' => $itemId, 'permissionId' => $permissionId], 'unshare-');
    }

    public function keepRevisionForever(string $itemId, string $revisionId): void
    {
        $this->recordStep('FILES:KEEP_REVISION', ['itemId' => $itemId, 'revisionId' => $revisionId], 'keep-');
    }

    public function uploadNewRevision(string $itemId, string $content, string $contentType, string $expectedHeadRevisionId): AgentConnectionSendResult
    {
        $this->requireCurrentRevision($itemId, $expectedHeadRevisionId);
        foreach ((array)(static::$world['drive']['items'] ?? []) as $itemIndex => $itemJson) {
            if ((string)($itemJson['id'] ?? '') === $itemId) {
                static::$world['drive']['items'][$itemIndex]['content'] = $content;
            }
        }
        $this->bumpDriveRevision($itemId);
        return $this->recordStep('FILES:UPLOAD', ['itemId' => $itemId, 'sizeBytes' => strlen($content)], 'revision-');
    }

    public function readGoogleDoc(string $documentId, int $maximumCharacters): AgentConnectionDocumentRead
    {
        $documentJson = (array)(static::driveWorld()['documents'][$documentId] ?? []);
        if ($documentJson === []) {
            throw new AgentConnectionRefusedException("No document $documentId.");
        }
        return GoogleDocumentStructuredReader::readDocument($documentJson, $maximumCharacters);
    }

    public function editGoogleDoc(AgentConnectionDocumentEditRequests $documentEditRequests): AgentConnectionSendResult
    {
        $this->requireCurrentRevision($documentEditRequests->documentId, $documentEditRequests->requiredRevisionId);
        $this->bumpDriveRevision($documentEditRequests->documentId);
        $sendResult = $this->recordStep('FILES:EDIT_DOC', ['documentId' => $documentEditRequests->documentId, 'requests' => (array)json_decode($documentEditRequests->providerRequestsJson, true)], 'edit-');
        $sendResult->revisionId = $this->getDriveItem($documentEditRequests->documentId)->getRevisionKey();
        return $sendResult;
    }

    public function describeSpreadsheet(string $spreadsheetId): AgentConnectionDocumentRead
    {
        $documentRead = AgentConnectionDocumentRead::newInstance();
        $documentRead->itemId = $spreadsheetId;
        $documentRead->kind = AgentConnectionDriveItem::KIND_GOOGLE_SHEET;
        $documentRead->title = $this->getDriveItem($spreadsheetId)->name;
        $documentRead->revisionId = $this->getDriveItem($spreadsheetId)->getRevisionKey();
        $lines = ['| Range | Rows |', '| --- | --- |'];
        foreach ((array)(static::driveWorld()['sheets'][$spreadsheetId]['ranges'] ?? []) as $range => $rows) {
            $lines[] = sprintf('| %s | %d |', $range, count((array)$rows));
        }
        $documentRead->markdown = implode("\n", $lines);
        return $documentRead;
    }

    public function readSheetRange(string $spreadsheetId, string $range): AgentConnectionSheetRange
    {
        $sheetRange = AgentConnectionSheetRange::newInstance();
        $sheetRange->range = $range;
        $sheetRange->rows = array_values((array)(static::driveWorld()['sheets'][$spreadsheetId]['ranges'][$this->findStoredSheetRangeKey($spreadsheetId, $range)] ?? []));
        return $sheetRange;
    }

    /** The key under which the fake holds this range: `'Sheet1'!A1:C3` finds `Sheet1!A1:C3`, as the provider would; else the range itself */
    protected function findStoredSheetRangeKey(string $spreadsheetId, string $range): string
    {
        $comparisonKey = AgentConnectionSheetRange::buildA1ComparisonKey($range);
        foreach (array_keys((array)(static::driveWorld()['sheets'][$spreadsheetId]['ranges'] ?? [])) as $storedRange) {
            if (AgentConnectionSheetRange::buildA1ComparisonKey((string)$storedRange) === $comparisonKey) {
                return (string)$storedRange;
            }
        }
        return $range;
    }

    public function updateSheetRange(string $spreadsheetId, AgentConnectionSheetRange $sheetRange): AgentConnectionSendResult
    {
        static::$world['drive']['sheets'][$spreadsheetId]['ranges'][$this->findStoredSheetRangeKey($spreadsheetId, $sheetRange->range)] = $sheetRange->rows;
        $this->bumpDriveRevision($spreadsheetId);
        return $this->recordStep('FILES:UPDATE_SHEET', ['spreadsheetId' => $spreadsheetId, 'range' => $sheetRange->range, 'rows' => $sheetRange->rows], 'sheet-');
    }

    public function appendSheetRows(string $spreadsheetId, AgentConnectionSheetRange $sheetRange): AgentConnectionSendResult
    {
        $storedRangeKey = $this->findStoredSheetRangeKey($spreadsheetId, $sheetRange->range);
        foreach ($sheetRange->rows as $row) {
            static::$world['drive']['sheets'][$spreadsheetId]['ranges'][$storedRangeKey][] = $row;
        }
        $this->bumpDriveRevision($spreadsheetId);
        return $this->recordStep('FILES:APPEND_SHEET', ['spreadsheetId' => $spreadsheetId, 'range' => $sheetRange->range, 'rows' => $sheetRange->rows], 'sheet-');
    }

    public function readSlides(string $presentationId, int $maximumCharacters): AgentConnectionDocumentRead
    {
        $presentationJson = (array)(static::driveWorld()['documents'][$presentationId] ?? []);
        if ($presentationJson === []) {
            throw new AgentConnectionRefusedException("No presentation $presentationId.");
        }
        return GoogleDocumentStructuredReader::readPresentation($presentationJson, $maximumCharacters);
    }

    public function editSlides(AgentConnectionDocumentEditRequests $documentEditRequests): AgentConnectionSendResult
    {
        $this->requireCurrentRevision($documentEditRequests->documentId, $documentEditRequests->requiredRevisionId);
        $this->bumpDriveRevision($documentEditRequests->documentId);
        $sendResult = $this->recordStep('FILES:EDIT_SLIDES', ['presentationId' => $documentEditRequests->documentId, 'requests' => (array)json_decode($documentEditRequests->providerRequestsJson, true)], 'edit-');
        $sendResult->revisionId = $this->getDriveItem($documentEditRequests->documentId)->getRevisionKey();
        return $sendResult;
    }

    public function listComments(string $itemId, bool $includeResolved): AgentConnectionDriveComments
    {
        $driveComments = AgentConnectionDriveComments::newInstance();
        foreach ((array)(static::driveWorld()['comments'][$itemId] ?? []) as $commentJson) {
            if (!$includeResolved && !empty($commentJson['resolved'])) {
                continue;
            }
            $driveComment = AgentConnectionDriveComment::newInstance();
            $driveComment->commentId = (string)($commentJson['id'] ?? '');
            $driveComment->authorName = (string)($commentJson['authorName'] ?? '');
            $driveComment->content = (string)($commentJson['content'] ?? '');
            $driveComment->quotedText = isset($commentJson['quotedText']) ? (string)$commentJson['quotedText'] : null;
            $driveComment->isResolved = !empty($commentJson['resolved']);
            $driveComments->add($driveComment);
        }
        return $driveComments;
    }

    public function createComment(string $itemId, string $content, ?string $quotedText): AgentConnectionSendResult
    {
        $sendResult = $this->recordStep('FILES:COMMENT', ['itemId' => $itemId, 'content' => $content, 'quotedText' => $quotedText], 'comment-');
        static::$world['drive']['comments'][$itemId][] = ['id' => $sendResult->externalId, 'content' => $content, 'quotedText' => $quotedText, 'authorName' => 'agent'];
        return $sendResult;
    }

    public function replyToComment(string $itemId, string $commentId, string $content): AgentConnectionSendResult
    {
        return $this->recordStep('FILES:REPLY', ['itemId' => $itemId, 'commentId' => $commentId, 'content' => $content], 'reply-');
    }

    public function resolveComment(string $itemId, string $commentId): AgentConnectionSendResult
    {
        foreach ((array)(static::$world['drive']['comments'][$itemId] ?? []) as $commentIndex => $commentJson) {
            if ((string)($commentJson['id'] ?? '') === $commentId) {
                static::$world['drive']['comments'][$itemId][$commentIndex]['resolved'] = true;
            }
        }
        return $this->recordStep('FILES:RESOLVE', ['itemId' => $itemId, 'commentId' => $commentId], 'resolve-');
    }

    public function createDriveFolder(string $parentFolderId, string $name): AgentConnectionDriveItem
    {
        return $this->addFakeDriveItem('FILES:CREATE_FOLDER', $parentFolderId, ['name' => $name, 'mimeType' => 'application/vnd.google-apps.folder', 'version' => '1']);
    }

    public function uploadNewDriveFile(string $parentFolderId, string $name, \DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent $stepContent): AgentConnectionDriveItem
    {
        $content = $this->readFakeStepContent($stepContent);
        return $this->addFakeDriveItem('FILES:UPLOAD_FILE', $parentFolderId, [
            'name' => $name, 'mimeType' => $stepContent->contentType, 'headRevisionId' => '1', 'size' => (string)strlen($content), 'content' => $content,
        ]);
    }

    public function replaceDriveFileContent(string $itemId, \DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent $stepContent, string $expectedHeadRevisionId): AgentConnectionDriveItem
    {
        $driveItem = $this->getDriveItem($itemId);
        if ($driveItem->kind !== AgentConnectionDriveItem::KIND_FILE) {
            throw new AgentConnectionRefusedException(sprintf('"%s" is no binary file: only the content of a binary file is replaced (a native document is edited, a folder has no content).', $driveItem->name));
        }
        $this->requireCurrentRevision($itemId, $expectedHeadRevisionId);
        $content = $this->readFakeStepContent($stepContent);
        foreach ((array)(static::$world['drive']['items'] ?? []) as $itemIndex => $itemJson) {
            if ((string)($itemJson['id'] ?? '') === $itemId) {
                static::$world['drive']['items'][$itemIndex]['content'] = $content;
                static::$world['drive']['items'][$itemIndex]['size'] = (string)strlen($content);
            }
        }
        $this->bumpDriveRevision($itemId);
        $this->recordStep('FILES:REPLACE_CONTENT', ['itemId' => $itemId, 'sizeBytes' => strlen($content)], 'revision-');
        return $this->getDriveItem($itemId);
    }

    public function createNativeDocument(string $parentFolderId, string $name, string $kind): AgentConnectionDriveItem
    {
        $mimeType = array_search($kind, AgentConnectionDriveItem::KIND_BY_MIME_TYPE, true);
        if (!is_string($mimeType) || !in_array($kind, [AgentConnectionDriveItem::KIND_GOOGLE_DOC, AgentConnectionDriveItem::KIND_GOOGLE_SHEET, AgentConnectionDriveItem::KIND_GOOGLE_SLIDES], true)) {
            throw new AgentConnectionRefusedException("No native document of the kind $kind is created here (a Google Doc, Sheet or Slides).");
        }
        $driveItem = $this->addFakeDriveItem('FILES:CREATE_DOCUMENT', $parentFolderId, ['name' => $name, 'mimeType' => $mimeType, 'version' => '1']);
        // an empty document a later read and edit find
        if ($kind === AgentConnectionDriveItem::KIND_GOOGLE_SHEET) {
            static::$world['drive']['sheets'][$driveItem->itemId] = ['ranges' => []];
        } elseif ($kind === AgentConnectionDriveItem::KIND_GOOGLE_DOC) {
            static::$world['drive']['documents'][$driveItem->itemId] = ['documentId' => $driveItem->itemId, 'title' => $name, 'revisionId' => '1', 'body' => ['content' => []]];
        } else {
            static::$world['drive']['documents'][$driveItem->itemId] = ['presentationId' => $driveItem->itemId, 'title' => $name, 'revisionId' => '1', 'slides' => []];
        }
        return $driveItem;
    }

    /** Like the provider's `files.copy`: a new file with the source's content and type, revision 1 */
    public function copyDriveItem(string $itemId, string $parentFolderId, string $name): AgentConnectionDriveItem
    {
        $sourceJson = $this->requireDriveItemJson($itemId);
        if ((string)($sourceJson['mimeType'] ?? '') === 'application/vnd.google-apps.folder') {
            throw AgentConnectionRefusedException::withProviderStatus('The drive provider refused (403): a folder cannot be copied, only files.', 403);
        }
        $copyJson = array_intersect_key($sourceJson, array_flip(['mimeType', 'size', 'content', 'fullText']));
        return $this->addFakeDriveItem('FILES:COPY_FILE', $parentFolderId, ['name' => $name, 'headRevisionId' => '1', 'version' => '1'] + $copyJson);
    }

    public function moveDriveItem(string $itemId, string $newParentFolderId): AgentConnectionDriveItem
    {
        $this->requireDriveItemJson($itemId);
        $this->requireFakeDriveFolderJson($newParentFolderId);
        // like the provider: a folder never moves into itself or below itself
        $ancestorId = $newParentFolderId;
        for ($depth = 0; $depth < 40 && $ancestorId !== null; $depth++) {
            if ($ancestorId === $itemId) {
                throw AgentConnectionRefusedException::withProviderStatus('The drive provider refused (403): a folder cannot be moved into itself.', 403);
            }
            $parentOfAncestorId = null;
            foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
                if ((string)($itemJson['id'] ?? '') === $ancestorId) {
                    $parentOfAncestorId = isset($itemJson['parents'][0]) ? (string)$itemJson['parents'][0] : null;
                }
            }
            $ancestorId = $parentOfAncestorId;
        }
        foreach ((array)(static::$world['drive']['items'] ?? []) as $itemIndex => $itemJson) {
            if ((string)($itemJson['id'] ?? '') === $itemId) {
                static::$world['drive']['items'][$itemIndex]['parents'] = [$newParentFolderId];
            }
        }
        $this->recordStep('FILES:MOVE', ['itemId' => $itemId, 'newParentFolderId' => $newParentFolderId], 'move-');
        return $this->getDriveItem($itemId);
    }

    public function renameDriveItem(string $itemId, string $newName): AgentConnectionDriveItem
    {
        $this->requireDriveItemJson($itemId);
        foreach ((array)(static::$world['drive']['items'] ?? []) as $itemIndex => $itemJson) {
            if ((string)($itemJson['id'] ?? '') === $itemId) {
                static::$world['drive']['items'][$itemIndex]['name'] = $newName;
            }
        }
        $this->recordStep('FILES:RENAME', ['itemId' => $itemId, 'newName' => $newName], 'rename-');
        return $this->getDriveItem($itemId);
    }

    /** The items of one shared drive (fixture key `driveId`); `$pageToken` is the offset of the page */
    public function searchDriveItemsInSharedDrive(string $sharedDriveId, string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $matchingItems = [];
        foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
            if ((string)($itemJson['driveId'] ?? '') === $sharedDriveId && empty($itemJson['trashed']) && static::matchesFakeSearch((array)$itemJson, $query)) {
                $matchingItems[] = (array)$itemJson;
            }
        }
        $pageOffset = max(0, (int)$pageToken);
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach (array_slice($matchingItems, $pageOffset, max(1, $pageSize)) as $itemJson) {
            $driveItem = GoogleDriveWorkspaceClient::toDriveItem($itemJson);
            $driveItems->add($driveItem);
        }
        $driveItems->nextPageToken = $pageOffset + max(1, $pageSize) < count($matchingItems) ? (string)($pageOffset + max(1, $pageSize)) : null;
        return $driveItems;
    }

    /** @return array<string, mixed> */
    protected function requireFakeDriveFolderJson(string $folderId): array
    {
        $folderJson = $this->requireDriveItemJson($folderId);
        if ((string)($folderJson['mimeType'] ?? '') !== 'application/vnd.google-apps.folder') {
            throw AgentConnectionRefusedException::withProviderStatus("The drive provider refused (400): $folderId is no folder.", 400);
        }
        return $folderJson;
    }

    /**
     * Adds an item to the world below `$parentFolderId` with the next deterministic id (`fake-new-<n>`), records the
     * step (never bytes) and answers the item.
     *
     * @param array<string, mixed> $itemJson provider file JSON without `id` and `parents`
     */
    protected function addFakeDriveItem(string $recordedOperation, string $parentFolderId, array $itemJson): AgentConnectionDriveItem
    {
        $parentFolderJson = $this->requireFakeDriveFolderJson($parentFolderId);
        $newItemNumber = 1;
        foreach ((array)(static::$world['drive']['items'] ?? []) as $existingItemJson) {
            if (str_starts_with((string)($existingItemJson['id'] ?? ''), 'fake-new-')) {
                $newItemNumber++;
            }
        }
        $itemJson = ['id' => 'fake-new-' . $newItemNumber] + $itemJson + [
            'parents' => [$parentFolderId],
            'capabilities' => ['canEdit' => true, 'canComment' => true, 'canShare' => true, 'canTrash' => true],
        ];
        if (isset($parentFolderJson['driveId'])) {
            $itemJson['driveId'] = (string)$parentFolderJson['driveId'];
        }
        static::$world['drive']['items'][] = $itemJson;
        $this->recordStep($recordedOperation, ['itemId' => $itemJson['id'], 'parentFolderId' => $parentFolderId, 'name' => (string)($itemJson['name'] ?? '')], 'item-');
        return GoogleDriveWorkspaceClient::toDriveItem($itemJson);
    }

    /** The whole content of a step's stream (a fixture is small); refused when it is not the size it names */
    protected function readFakeStepContent(\DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent $stepContent): string
    {
        if ($stepContent->stream->isSeekable()) {
            $stepContent->stream->rewind();
        }
        $content = $stepContent->stream->getContents();
        if (strlen($content) !== $stepContent->sizeBytes) {
            throw new AgentConnectionRefusedException(sprintf('The content to upload has %d bytes, not the %d it names; the upload was not finished.', strlen($content), $stepContent->sizeBytes));
        }
        return $content;
    }

    /**
     * The folders whose name contains `$query`, shared drives first (fixture: a folder item whose `driveId` is its own
     * id); `$pageToken` is the offset of the page.
     */
    public function searchDriveFolders(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $sharedDrivesJson = [];
        $foldersJson = [];
        foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
            if ((string)($itemJson['mimeType'] ?? '') !== 'application/vnd.google-apps.folder' || !empty($itemJson['trashed'])
                || ($query !== '' && mb_stripos((string)($itemJson['name'] ?? ''), $query) === false)
            ) {
                continue;
            }
            if (isset($itemJson['driveId']) && (string)$itemJson['driveId'] === (string)($itemJson['id'] ?? '')) {
                $sharedDrivesJson[] = (array)$itemJson;
                continue;
            }
            $foldersJson[] = (array)$itemJson;
        }
        $matchingItemsJson = [...$sharedDrivesJson, ...$foldersJson];
        $pageOffset = max(0, (int)$pageToken);
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach (array_slice($matchingItemsJson, $pageOffset, max(1, $pageSize)) as $itemJson) {
            $driveItem = GoogleDriveWorkspaceClient::toDriveItem($itemJson);
            $driveItems->add($driveItem);
        }
        $driveItems->nextPageToken = $pageOffset + max(1, $pageSize) < count($matchingItemsJson) ? (string)($pageOffset + max(1, $pageSize)) : null;
        return $driveItems;
    }

    /**
     * The shared drives of the fixture (a folder item whose `driveId` is its own id), by name; the drive's own
     * capabilities come from the fixture key `capabilities` (`canManageMembers`, `canShare`). `$pageToken` is the offset.
     */
    public function listSharedDrives(?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $sharedDrives = [];
        foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
            if (!isset($itemJson['driveId']) || (string)$itemJson['driveId'] !== (string)($itemJson['id'] ?? '') || !empty($itemJson['trashed'])) {
                continue;
            }
            $sharedDrive = GoogleDriveWorkspaceClient::toDriveItem((array)$itemJson);
            $sharedDrive->canManageMembers = !empty($itemJson['capabilities']['canManageMembers']);
            $sharedDrives[] = $sharedDrive;
        }
        return GoogleDriveWorkspaceClient::pageOfSharedDrives($sharedDrives, $pageToken, $pageSize);
    }

    /** {@see DriveAgentConnectionAdapter::searchDriveFoldersWithFilters()} over the fixture (drive lane, appended) */
    public function searchDriveFoldersWithFilters(string $query, ?string $pageToken, int $pageSize, \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters): AgentConnectionDriveItems
    {
        $searchFilters->requireSupported($this->getSupportedDriveFolderSearchFilters());
        $belowFolderIds = $searchFilters->inFolderId !== null ? $this->findFakeFolderTreeIds($searchFilters->inFolderId) : null;
        $sharedDrivesJson = [];
        $foldersJson = [];
        foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
            $itemJson = (array)$itemJson;
            if ((string)($itemJson['mimeType'] ?? '') !== 'application/vnd.google-apps.folder' || !empty($itemJson['trashed'])
                || ($query !== '' && mb_stripos((string)($itemJson['name'] ?? ''), $query) === false)
            ) {
                continue;
            }
            $isSharedDrive = isset($itemJson['driveId']) && (string)$itemJson['driveId'] === (string)($itemJson['id'] ?? '');
            if ($isSharedDrive) {
                if ($searchFilters->allowsSharedDrives()) {
                    $sharedDrivesJson[] = $itemJson;
                }
                continue;
            }
            if (!$searchFilters->matchesType((string)$itemJson['mimeType'], false)
                || !\DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::matchesDayRange(isset($itemJson['modifiedTime']) ? (string)$itemJson['modifiedTime'] : null, $searchFilters->modifiedFrom, $searchFilters->modifiedTo)
                || !\DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::matchesDayRange(isset($itemJson['createdTime']) ? (string)$itemJson['createdTime'] : null, $searchFilters->createdFrom, $searchFilters->createdTo)
                || ($belowFolderIds !== null && array_intersect((array)($itemJson['parents'] ?? []), $belowFolderIds) === [])
            ) {
                continue;
            }
            $foldersJson[] = $itemJson;
        }
        $matchingItemsJson = [...$sharedDrivesJson, ...$foldersJson];
        $pageOffset = max(0, (int)$pageToken);
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach (array_slice($matchingItemsJson, $pageOffset, max(1, $pageSize)) as $itemJson) {
            $driveItem = GoogleDriveWorkspaceClient::toDriveItem($itemJson);
            $driveItems->add($driveItem);
        }
        $driveItems->nextPageToken = $pageOffset + max(1, $pageSize) < count($matchingItemsJson) ? (string)($pageOffset + max(1, $pageSize)) : null;
        return $driveItems;
    }

    /** @return string[] */
    public function getSupportedDriveFolderSearchFilters(): array
    {
        return \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::FOLDER_SEARCH_FILTERS;
    }

    /** @return string[] a folder of the fixture and every folder below it */
    protected function findFakeFolderTreeIds(string $folderId): array
    {
        $folderIds = [$folderId];
        $pendingFolderIds = [$folderId];
        while ($pendingFolderIds !== []) {
            $parentId = array_shift($pendingFolderIds);
            foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
                $itemJson = (array)$itemJson;
                $childId = (string)($itemJson['id'] ?? '');
                if ((string)($itemJson['mimeType'] ?? '') === 'application/vnd.google-apps.folder' && in_array($parentId, (array)($itemJson['parents'] ?? []), true) && !in_array($childId, $folderIds, true)) {
                    $folderIds[] = $childId;
                    $pendingFolderIds[] = $childId;
                }
            }
        }
        return $folderIds;
    }

    /** {@see DriveAgentConnectionAdapter::searchDriveItemsWithFilters()} over the fixture (drive lane, appended) */
    public function searchDriveItemsWithFilters(string $query, ?string $pageToken, int $pageSize, \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters, ?string $sharedDriveId = null): AgentConnectionDriveItems
    {
        $searchFilters->requireSupported($this->getSupportedDriveItemSearchFilters());
        $belowFolderIds = $searchFilters->inFolderId !== null ? $this->findFakeFolderTreeIds($searchFilters->inFolderId) : null;
        $matchingItemsJson = [];
        foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
            $itemJson = (array)$itemJson;
            $isSharedDrive = isset($itemJson['driveId']) && (string)$itemJson['driveId'] === (string)($itemJson['id'] ?? '');
            $mimeType = (string)($itemJson['mimeType'] ?? '');
            $sizeBytes = isset($itemJson['size']) ? (int)$itemJson['size'] : null;
            if (!empty($itemJson['trashed']) || $isSharedDrive
                || ($sharedDriveId !== null && (string)($itemJson['driveId'] ?? '') !== $sharedDriveId)
                || !static::matchesFakeSearch($itemJson, $query)
                || !$searchFilters->matchesType($mimeType, false)
                || !\DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::matchesDayRange(isset($itemJson['modifiedTime']) ? (string)$itemJson['modifiedTime'] : null, $searchFilters->modifiedFrom, $searchFilters->modifiedTo)
                || !\DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::matchesDayRange(isset($itemJson['createdTime']) ? (string)$itemJson['createdTime'] : null, $searchFilters->createdFrom, $searchFilters->createdTo)
                || !$searchFilters->matchesSize($mimeType === 'application/vnd.google-apps.folder' ? null : $sizeBytes)
                || ($belowFolderIds !== null && array_intersect((array)($itemJson['parents'] ?? []), $belowFolderIds) === [])
            ) {
                continue;
            }
            $matchingItemsJson[] = $itemJson;
        }
        $pageOffset = max(0, (int)$pageToken);
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach (array_slice($matchingItemsJson, $pageOffset, max(1, $pageSize)) as $itemJson) {
            $driveItem = GoogleDriveWorkspaceClient::toDriveItem($itemJson);
            $driveItems->add($driveItem);
        }
        $driveItems->nextPageToken = $pageOffset + max(1, $pageSize) < count($matchingItemsJson) ? (string)($pageOffset + max(1, $pageSize)) : null;
        return $driveItems;
    }

    /**
     * {@see \DDD\Domain\AI\Services\Connections\Adapters\MyDriveSearchingDriveAgentConnectionAdapter::searchDriveItemsInMyDrive()}
     * over the fixture: the items of no shared drive (no `driveId`), as the provider's user corpus
     */
    public function searchDriveItemsInMyDrive(string $query, ?string $pageToken, int $pageSize, ?\DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters = null): AgentConnectionDriveItems
    {
        $searchFilters ??= new \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters();
        $searchFilters->requireSupported($this->getSupportedDriveItemSearchFilters());
        $belowFolderIds = $searchFilters->inFolderId !== null ? $this->findFakeFolderTreeIds($searchFilters->inFolderId) : null;
        $matchingItemsJson = [];
        foreach ((array)(static::driveWorld()['items'] ?? []) as $itemJson) {
            $itemJson = (array)$itemJson;
            $mimeType = (string)($itemJson['mimeType'] ?? '');
            $sizeBytes = isset($itemJson['size']) ? (int)$itemJson['size'] : null;
            if (!empty($itemJson['trashed']) || (string)($itemJson['driveId'] ?? '') !== ''
                || !static::matchesFakeSearch($itemJson, $query)
                || !$searchFilters->matchesType($mimeType, false)
                || !\DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::matchesDayRange(isset($itemJson['modifiedTime']) ? (string)$itemJson['modifiedTime'] : null, $searchFilters->modifiedFrom, $searchFilters->modifiedTo)
                || !\DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::matchesDayRange(isset($itemJson['createdTime']) ? (string)$itemJson['createdTime'] : null, $searchFilters->createdFrom, $searchFilters->createdTo)
                || !$searchFilters->matchesSize($mimeType === 'application/vnd.google-apps.folder' ? null : $sizeBytes)
                || ($belowFolderIds !== null && array_intersect((array)($itemJson['parents'] ?? []), $belowFolderIds) === [])
            ) {
                continue;
            }
            $matchingItemsJson[] = $itemJson;
        }
        $pageOffset = max(0, (int)$pageToken);
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach (array_slice($matchingItemsJson, $pageOffset, max(1, $pageSize)) as $itemJson) {
            $driveItem = GoogleDriveWorkspaceClient::toDriveItem($itemJson);
            $driveItems->add($driveItem);
        }
        $driveItems->nextPageToken = $pageOffset + max(1, $pageSize) < count($matchingItemsJson) ? (string)($pageOffset + max(1, $pageSize)) : null;
        return $driveItems;
    }

    /** @return string[] */
    public function getSupportedDriveItemSearchFilters(): array
    {
        return \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::ITEM_SEARCH_FILTERS;
    }
}
