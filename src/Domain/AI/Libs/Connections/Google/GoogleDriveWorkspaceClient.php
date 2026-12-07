<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Connections\Google;

use DDD\Domain\AI\Libs\Connections\CappedStreamReader;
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
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\Documents\GoogleDocumentStructuredReader;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;

/**
 * The Drive, Docs, Sheets and Slides REST calls of a drive connection, over the HTTP client the connection's token
 * authorizes (`Google\Client::authorize()`). Shared drives are included everywhere. A refusal of the provider (stale
 * revision, missing right) becomes an {@see AgentConnectionRefusedException} with its reason; other failures an
 * {@see AgentConnectionProviderException}.
 */
class GoogleDriveWorkspaceClient
{
    public const string DRIVE_URL = 'https://www.googleapis.com/drive/v3/';
    public const string UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/';
    public const string DOCS_URL = 'https://docs.googleapis.com/v1/documents/';
    public const string SHEETS_URL = 'https://sheets.googleapis.com/v4/spreadsheets/';
    public const string SLIDES_URL = 'https://slides.googleapis.com/v1/presentations/';

    /** @var string The name `files.get` answers for the top folder of a shared drive (not the drive's name) */
    public const string SHARED_DRIVE_ROOT_FILES_NAME = 'Drive';

    public const string ITEM_FIELDS = 'id,name,mimeType,parents,size,md5Checksum,headRevisionId,version,modifiedTime,webViewLink,driveId,trashed,ownedByMe,capabilities(canEdit,canComment,canShare,canTrash),lastModifyingUser(displayName)';

    /** @var array<string, string> the rendition of a native document when bytes are asked without a format */
    public const array DEFAULT_EXPORT_MIME_TYPES = [
        'application/vnd.google-apps.document' => 'application/pdf',
        'application/vnd.google-apps.spreadsheet' => 'application/pdf',
        'application/vnd.google-apps.presentation' => 'application/pdf',
    ];

    public function __construct(protected ClientInterface $httpClient)
    {
    }

    /**
     * The item. A shared drive's top folder (its id is the drive's id) carries the drive's own name: `files.get`
     * answers the generic {@see SHARED_DRIVE_ROOT_FILES_NAME} for it, so the name comes from `drives.get`; a token
     * without that read keeps the generic one (logged).
     */
    public function getDriveItem(string $itemId): AgentConnectionDriveItem
    {
        $driveItem = static::toDriveItem($this->requestJson('GET', static::DRIVE_URL . 'files/' . rawurlencode($itemId), ['fields' => static::ITEM_FIELDS, 'supportsAllDrives' => 'true']));
        if (!$driveItem->isSharedDriveRoot()) {
            return $driveItem;
        }
        try {
            $sharedDriveName = trim((string)($this->requestJson('GET', static::DRIVE_URL . 'drives/' . rawurlencode($driveItem->itemId), ['fields' => 'name'])['name'] ?? ''));
        } catch (AgentConnectionRefusedException $driveReadRefused) {
            DDDService::instance()->getLogger()->info('[GoogleDriveWorkspaceClient] name of a shared drive not read', [
                'driveId' => $driveItem->itemId,
                'reason' => mb_substr($driveReadRefused->getMessage(), 0, 300),
            ]);
            return $driveItem;
        }
        if ($sharedDriveName !== '') {
            $driveItem->name = $sharedDriveName;
        }
        return $driveItem;
    }

    public function listFolderChildren(string $folderId, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        return $this->listFiles("'" . static::escapeQueryValue($folderId) . "' in parents and trashed = false", $pageToken, $pageSize, null);
    }

    public function searchDriveItems(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $escapedQuery = static::escapeQueryValue($query);
        return $this->listFiles("trashed = false and (name contains '$escapedQuery' or fullText contains '$escapedQuery')", $pageToken, $pageSize, null);
    }

    public function listSharedWithMe(?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        return $this->listFiles('sharedWithMe = true and trashed = false', $pageToken, $pageSize, null);
    }

    public function getChangesStartToken(?string $sharedDriveId): string
    {
        $queryParameters = ['supportsAllDrives' => 'true'];
        if ($sharedDriveId !== null) {
            $queryParameters['driveId'] = $sharedDriveId;
        }
        return (string)($this->requestJson('GET', static::DRIVE_URL . 'changes/startPageToken', $queryParameters)['startPageToken'] ?? '');
    }

    public function listChanges(string $pageToken, ?string $sharedDriveId): AgentConnectionDriveChanges
    {
        $queryParameters = [
            'pageToken' => $pageToken, 'pageSize' => '500', 'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true',
            'fields' => 'nextPageToken,newStartPageToken,changes(removed,fileId,file(' . static::ITEM_FIELDS . '))',
        ];
        if ($sharedDriveId !== null) {
            $queryParameters['driveId'] = $sharedDriveId;
        }
        $changesJson = $this->requestJson('GET', static::DRIVE_URL . 'changes', $queryParameters);
        $driveChanges = AgentConnectionDriveChanges::newInstance();
        foreach ((array)($changesJson['changes'] ?? []) as $changeJson) {
            if (!empty($changeJson['removed']) || !isset($changeJson['file']) || !empty($changeJson['file']['trashed'])) {
                $driveChanges->removedItemIds[] = (string)($changeJson['fileId'] ?? '');
                continue;
            }
            $addedElement = static::toDriveItem((array)$changeJson['file']);
            $driveChanges->changedItems->add($addedElement);
        }
        $driveChanges->nextPageToken = isset($changesJson['nextPageToken']) ? (string)$changesJson['nextPageToken'] : null;
        $driveChanges->newStartPageToken = isset($changesJson['newStartPageToken']) ? (string)$changesJson['newStartPageToken'] : null;
        return $driveChanges;
    }

    public function downloadDriveItem(string $itemId, ?string $exportMimeType, int $maximumBytes): AgentConnectionDriveDownload
    {
        $driveItem = $this->getDriveItem($itemId);
        if ($driveItem->isFolder()) {
            throw new AgentConnectionRefusedException('A folder has no content.');
        }
        $exportMimeType ??= static::DEFAULT_EXPORT_MIME_TYPES[$driveItem->mimeType] ?? null;
        if ($driveItem->kind === AgentConnectionDriveItem::KIND_GOOGLE_OTHER) {
            throw new AgentConnectionRefusedException("The native type {$driveItem->mimeType} has no rendition here.");
        }
        if (!$driveItem->isNativeDocument() && $driveItem->sizeBytes !== null && $driveItem->sizeBytes > $maximumBytes) {
            throw new AgentConnectionRefusedException(sprintf('"%s" has %d MB; at most %d MB are read.', $driveItem->name, (int)ceil($driveItem->sizeBytes / 1048576), intdiv($maximumBytes, 1048576)));
        }
        // streamed and read up to the limit: an export has no size beforehand, a file may be larger than it says
        $response = $driveItem->isNativeDocument()
            ? $this->request('GET', static::DRIVE_URL . 'files/' . rawurlencode($itemId) . '/export', ['mimeType' => (string)$exportMimeType], streamBody: true)
            : $this->request('GET', static::DRIVE_URL . 'files/' . rawurlencode($itemId), ['alt' => 'media', 'supportsAllDrives' => 'true'], streamBody: true);
        $content = CappedStreamReader::read($response->getBody(), $maximumBytes);
        if ($content === null) {
            throw new AgentConnectionRefusedException(sprintf('"%s" is larger than %d MB.', $driveItem->name, intdiv($maximumBytes, 1048576)));
        }
        $driveDownload = AgentConnectionDriveDownload::newInstance();
        $driveDownload->itemId = $itemId;
        $driveDownload->revisionKey = $driveItem->getRevisionKey();
        $driveDownload->fileName = $driveItem->name;
        $driveDownload->contentType = $driveItem->isNativeDocument() ? (string)$exportMimeType : $driveItem->mimeType;
        $driveDownload->content = $content;
        return $driveDownload;
    }

    public function trashDriveItem(string $itemId): AgentConnectionSendResult
    {
        $this->requestJson('PATCH', static::DRIVE_URL . 'files/' . rawurlencode($itemId), ['supportsAllDrives' => 'true', 'fields' => 'id'], ['trashed' => true]);
        return static::sendResult($itemId);
    }

    public function shareDriveItem(string $itemId, string $emailAddress, string $role): AgentConnectionSendResult
    {
        if (!in_array($role, ['reader', 'commenter', 'writer', 'fileOrganizer'], true)) {
            throw new AgentConnectionRefusedException("The role $role is not granted here (never organizer).");
        }
        $permissionJson = $this->requestJson(
            'POST',
            static::DRIVE_URL . 'files/' . rawurlencode($itemId) . '/permissions',
            ['supportsAllDrives' => 'true', 'sendNotificationEmail' => 'false', 'fields' => 'id'],
            ['type' => 'user', 'role' => $role, 'emailAddress' => $emailAddress]
        );
        return static::sendResult((string)($permissionJson['id'] ?? ''));
    }

    public function unshareDriveItem(string $itemId, string $permissionId): AgentConnectionSendResult
    {
        $this->request('DELETE', static::DRIVE_URL . 'files/' . rawurlencode($itemId) . '/permissions/' . rawurlencode($permissionId), ['supportsAllDrives' => 'true']);
        return static::sendResult($permissionId);
    }

    public function keepRevisionForever(string $itemId, string $revisionId): void
    {
        $this->requestJson('PATCH', static::DRIVE_URL . 'files/' . rawurlencode($itemId) . '/revisions/' . rawurlencode($revisionId), ['fields' => 'id'], ['keepForever' => true]);
    }

    public function uploadNewRevision(string $itemId, string $content, string $contentType, string $expectedHeadRevisionId): AgentConnectionSendResult
    {
        $driveItem = $this->getDriveItem($itemId);
        if ($driveItem->getRevisionKey() !== $expectedHeadRevisionId) {
            throw new AgentConnectionRefusedException(sprintf('"%s" changed since it was read (revision %s, now %s); read it again.', $driveItem->name, $expectedHeadRevisionId, $driveItem->getRevisionKey()));
        }
        $uploadJson = $this->decode($this->request('PATCH', static::UPLOAD_URL . 'files/' . rawurlencode($itemId), ['uploadType' => 'media', 'supportsAllDrives' => 'true', 'fields' => 'id,headRevisionId'], null, $content, $contentType));
        return static::sendResult((string)($uploadJson['headRevisionId'] ?? $itemId));
    }

    public function readGoogleDoc(string $documentId, int $maximumCharacters): AgentConnectionDocumentRead
    {
        return GoogleDocumentStructuredReader::readDocument($this->requestJson('GET', static::DOCS_URL . rawurlencode($documentId)), $maximumCharacters);
    }

    public function editGoogleDoc(AgentConnectionDocumentEditRequests $documentEditRequests): AgentConnectionSendResult
    {
        $batchUpdateJson = $this->requestJson('POST', static::DOCS_URL . rawurlencode($documentEditRequests->documentId) . ':batchUpdate', [], [
            'requests' => (array)json_decode($documentEditRequests->providerRequestsJson, true),
            'writeControl' => ['requiredRevisionId' => $documentEditRequests->requiredRevisionId],
        ]);
        return static::editResult($documentEditRequests->documentId, $batchUpdateJson);
    }

    public function describeSpreadsheet(string $spreadsheetId): AgentConnectionDocumentRead
    {
        $spreadsheetJson = $this->requestJson('GET', static::SHEETS_URL . rawurlencode($spreadsheetId), ['fields' => 'properties.title,sheets.properties,namedRanges']);
        $documentRead = AgentConnectionDocumentRead::newInstance();
        $documentRead->itemId = $spreadsheetId;
        $documentRead->kind = AgentConnectionDriveItem::KIND_GOOGLE_SHEET;
        $documentRead->title = (string)($spreadsheetJson['properties']['title'] ?? '');
        $documentRead->revisionId = $this->getDriveItem($spreadsheetId)->getRevisionKey();
        $lines = ['| Sheet | Rows | Columns |', '| --- | --- | --- |'];
        foreach ((array)($spreadsheetJson['sheets'] ?? []) as $sheetJson) {
            $sheetProperties = (array)($sheetJson['properties'] ?? []);
            $lines[] = sprintf('| %s | %d | %d |', str_replace('|', '\|', (string)($sheetProperties['title'] ?? '')), (int)($sheetProperties['gridProperties']['rowCount'] ?? 0), (int)($sheetProperties['gridProperties']['columnCount'] ?? 0));
        }
        foreach ((array)($spreadsheetJson['namedRanges'] ?? []) as $namedRangeJson) {
            $lines[] = 'Named range: ' . (string)($namedRangeJson['name'] ?? '');
        }
        $documentRead->markdown = implode("\n", $lines);
        return $documentRead;
    }

    public function readSheetRange(string $spreadsheetId, string $range): AgentConnectionSheetRange
    {
        $gridJson = $this->requestJson('GET', static::SHEETS_URL . rawurlencode($spreadsheetId), [
            'ranges' => $range, 'includeGridData' => 'true', 'fields' => 'sheets.data.rowData.values.userEnteredValue',
        ]);
        $sheetRange = AgentConnectionSheetRange::newInstance();
        $sheetRange->range = $range;
        foreach ((array)($gridJson['sheets'][0]['data'][0]['rowData'] ?? []) as $rowJson) {
            $row = [];
            foreach ((array)($rowJson['values'] ?? []) as $cellJson) {
                $row[] = static::cellValue((array)($cellJson['userEnteredValue'] ?? []));
            }
            $sheetRange->rows[] = $row;
        }
        return $sheetRange;
    }

    public function updateSheetRange(string $spreadsheetId, AgentConnectionSheetRange $sheetRange): AgentConnectionSendResult
    {
        $this->requestJson('PUT', static::SHEETS_URL . rawurlencode($spreadsheetId) . '/values/' . rawurlencode($sheetRange->range), ['valueInputOption' => 'USER_ENTERED'], [
            'range' => $sheetRange->range, 'majorDimension' => 'ROWS', 'values' => $sheetRange->rows,
        ]);
        return static::sendResult($spreadsheetId);
    }

    public function appendSheetRows(string $spreadsheetId, AgentConnectionSheetRange $sheetRange): AgentConnectionSendResult
    {
        $this->requestJson('POST', static::SHEETS_URL . rawurlencode($spreadsheetId) . '/values/' . rawurlencode($sheetRange->range) . ':append', ['valueInputOption' => 'USER_ENTERED', 'insertDataOption' => 'INSERT_ROWS'], [
            'majorDimension' => 'ROWS', 'values' => $sheetRange->rows,
        ]);
        return static::sendResult($spreadsheetId);
    }

    public function readSlides(string $presentationId, int $maximumCharacters): AgentConnectionDocumentRead
    {
        return GoogleDocumentStructuredReader::readPresentation($this->requestJson('GET', static::SLIDES_URL . rawurlencode($presentationId)), $maximumCharacters);
    }

    public function editSlides(AgentConnectionDocumentEditRequests $documentEditRequests): AgentConnectionSendResult
    {
        $batchUpdateJson = $this->requestJson('POST', static::SLIDES_URL . rawurlencode($documentEditRequests->documentId) . ':batchUpdate', [], [
            'requests' => (array)json_decode($documentEditRequests->providerRequestsJson, true),
            'writeControl' => ['requiredRevisionId' => $documentEditRequests->requiredRevisionId],
        ]);
        return static::editResult($documentEditRequests->documentId, $batchUpdateJson);
    }

    public function listComments(string $itemId, bool $includeResolved): AgentConnectionDriveComments
    {
        $commentsJson = $this->requestJson('GET', static::DRIVE_URL . 'files/' . rawurlencode($itemId) . '/comments', [
            'pageSize' => '100',
            'fields' => 'comments(id,content,quotedFileContent,resolved,createdTime,author(displayName),replies(id,content,author(displayName)))',
        ]);
        $driveComments = AgentConnectionDriveComments::newInstance();
        foreach ((array)($commentsJson['comments'] ?? []) as $commentJson) {
            if (!$includeResolved && !empty($commentJson['resolved'])) {
                continue;
            }
            $driveComment = AgentConnectionDriveComment::newInstance();
            $driveComment->commentId = (string)($commentJson['id'] ?? '');
            $driveComment->authorName = (string)($commentJson['author']['displayName'] ?? '');
            $driveComment->content = (string)($commentJson['content'] ?? '');
            $driveComment->quotedText = isset($commentJson['quotedFileContent']['value']) ? (string)$commentJson['quotedFileContent']['value'] : null;
            $driveComment->isResolved = !empty($commentJson['resolved']);
            $driveComment->createdAt = isset($commentJson['createdTime']) ? DateTime::fromString((string)$commentJson['createdTime']) : null;
            foreach ((array)($commentJson['replies'] ?? []) as $replyJson) {
                $reply = AgentConnectionDriveComment::newInstance();
                $reply->commentId = (string)($replyJson['id'] ?? '');
                $reply->authorName = (string)($replyJson['author']['displayName'] ?? '');
                $reply->content = (string)($replyJson['content'] ?? '');
                $driveComment->replies->add($reply);
            }
            $driveComments->add($driveComment);
        }
        return $driveComments;
    }

    public function createComment(string $itemId, string $content, ?string $quotedText): AgentConnectionSendResult
    {
        $body = ['content' => $content];
        if ($quotedText !== null && $quotedText !== '') {
            $body['quotedFileContent'] = ['value' => $quotedText, 'mimeType' => 'text/plain'];
        }
        $commentJson = $this->requestJson('POST', static::DRIVE_URL . 'files/' . rawurlencode($itemId) . '/comments', ['fields' => 'id'], $body);
        return static::sendResult((string)($commentJson['id'] ?? ''));
    }

    public function replyToComment(string $itemId, string $commentId, string $content): AgentConnectionSendResult
    {
        $replyJson = $this->requestJson('POST', static::DRIVE_URL . 'files/' . rawurlencode($itemId) . '/comments/' . rawurlencode($commentId) . '/replies', ['fields' => 'id'], ['content' => $content]);
        return static::sendResult((string)($replyJson['id'] ?? ''));
    }

    public function resolveComment(string $itemId, string $commentId): AgentConnectionSendResult
    {
        $replyJson = $this->requestJson('POST', static::DRIVE_URL . 'files/' . rawurlencode($itemId) . '/comments/' . rawurlencode($commentId) . '/replies', ['fields' => 'id'], ['action' => 'resolve', 'content' => '']);
        return static::sendResult((string)($replyJson['id'] ?? $commentId));
    }

    /**
     * `files.list`: over the user's corpus and every shared drive, over one shared drive (`$sharedDriveId`,
     * `corpora=drive`), or with `$onlyUserCorpus` over the user's own corpus without any shared drive's items
     * (`corpora=user`, `includeItemsFromAllDrives=false`: My Drive and what others shared with the account)
     */
    protected function listFiles(string $query, ?string $pageToken, int $pageSize, ?string $sharedDriveId, bool $onlyUserCorpus = false): AgentConnectionDriveItems
    {
        $queryParameters = [
            'q' => $query, 'pageSize' => (string)max(1, min(1000, $pageSize)), 'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => $onlyUserCorpus ? 'false' : 'true',
            'fields' => 'nextPageToken,files(' . static::ITEM_FIELDS . ')',
        ];
        if ($onlyUserCorpus) {
            $queryParameters['corpora'] = 'user';
        }
        // The provider refuses a sort order on a query with a fullText term (403 "Sorting is not supported for queries
        // with fullText terms"); such a query answers by relevance.
        if (!str_contains($query, 'fullText contains')) {
            $queryParameters['orderBy'] = 'folder,name';
        }
        if ($pageToken !== null) {
            $queryParameters['pageToken'] = $pageToken;
        }
        if ($sharedDriveId !== null) {
            $queryParameters['driveId'] = $sharedDriveId;
            $queryParameters['corpora'] = 'drive';
        }
        $listJson = $this->requestJson('GET', static::DRIVE_URL . 'files', $queryParameters);
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach ((array)($listJson['files'] ?? []) as $fileJson) {
            $addedElement = static::toDriveItem((array)$fileJson);
            $driveItems->add($addedElement);
        }
        $driveItems->nextPageToken = isset($listJson['nextPageToken']) ? (string)$listJson['nextPageToken'] : null;
        return $driveItems;
    }

    /** @param array<string, mixed> $fileJson */
    public static function toDriveItem(array $fileJson): AgentConnectionDriveItem
    {
        $driveItem = AgentConnectionDriveItem::newInstance();
        $driveItem->itemId = (string)($fileJson['id'] ?? '');
        $driveItem->name = (string)($fileJson['name'] ?? '');
        $driveItem->mimeType = (string)($fileJson['mimeType'] ?? '');
        $driveItem->kind = AgentConnectionDriveItem::kindOfMimeType($driveItem->mimeType);
        $driveItem->parentIds = array_values(array_map('strval', (array)($fileJson['parents'] ?? [])));
        $driveItem->sizeBytes = isset($fileJson['size']) ? (int)$fileJson['size'] : null;
        $driveItem->md5Checksum = isset($fileJson['md5Checksum']) ? (string)$fileJson['md5Checksum'] : null;
        $driveItem->headRevisionId = isset($fileJson['headRevisionId']) ? (string)$fileJson['headRevisionId'] : null;
        $driveItem->version = isset($fileJson['version']) ? (string)$fileJson['version'] : null;
        $driveItem->modifiedAt = isset($fileJson['modifiedTime']) ? DateTime::fromString((string)$fileJson['modifiedTime']) : null;
        $driveItem->webViewLink = isset($fileJson['webViewLink']) ? (string)$fileJson['webViewLink'] : null;
        $driveItem->driveId = isset($fileJson['driveId']) ? (string)$fileJson['driveId'] : null;
        $driveItem->isTrashed = !empty($fileJson['trashed']);
        // absent in a shared drive (its items belong to the drive) and in answers asked without the field
        $driveItem->isOwnedByConnectedAccount = array_key_exists('ownedByMe', $fileJson) ? (bool)$fileJson['ownedByMe'] : null;
        // Google answers the user of the last change only where the caller may see it (missing for anonymous edits)
        $modifiedByName = trim((string)($fileJson['lastModifyingUser']['displayName'] ?? ''));
        $driveItem->modifiedByName = $modifiedByName !== '' ? $modifiedByName : null;
        $capabilities = (array)($fileJson['capabilities'] ?? []);
        $driveItem->canEdit = !empty($capabilities['canEdit']);
        $driveItem->canComment = !empty($capabilities['canComment']);
        $driveItem->canShare = !empty($capabilities['canShare']);
        $driveItem->canTrash = !empty($capabilities['canTrash']);
        // a capability of the drives resource, never of a file (asking files for it answers 400): not read here
        $driveItem->canManageMembers = false;
        return $driveItem;
    }

    /** @param array<string, mixed> $userEnteredValue */
    protected static function cellValue(array $userEnteredValue): string|int|float|bool|null
    {
        if (array_key_exists('formulaValue', $userEnteredValue)) {
            return (string)$userEnteredValue['formulaValue'];
        }
        if (array_key_exists('numberValue', $userEnteredValue)) {
            return is_int($userEnteredValue['numberValue']) ? $userEnteredValue['numberValue'] : (float)$userEnteredValue['numberValue'];
        }
        if (array_key_exists('boolValue', $userEnteredValue)) {
            return (bool)$userEnteredValue['boolValue'];
        }
        return array_key_exists('stringValue', $userEnteredValue) ? (string)$userEnteredValue['stringValue'] : null;
    }

    protected static function escapeQueryValue(string $value): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
    }

    protected static function sendResult(string $externalId): AgentConnectionSendResult
    {
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = $externalId;
        return $sendResult;
    }

    /**
     * The result of a `batchUpdate` of a native document: the answer's `writeControl.requiredRevisionId` is the
     * revision the edit left the document at (null when the provider names none).
     *
     * @param string $documentId
     * @param array<string, mixed> $batchUpdateJson the provider's answer
     * @return AgentConnectionSendResult
     */
    public static function editResult(string $documentId, array $batchUpdateJson): AgentConnectionSendResult
    {
        $sendResult = static::sendResult($documentId);
        $revisionId = $batchUpdateJson['writeControl']['requiredRevisionId'] ?? null;
        $sendResult->revisionId = is_string($revisionId) && $revisionId !== '' ? $revisionId : null;
        return $sendResult;
    }

    /**
     * @param array<string, string> $queryParameters
     * @param array<string, mixed>|null $jsonBody
     * @return array<string, mixed>
     */
    protected function requestJson(string $method, string $url, array $queryParameters = [], ?array $jsonBody = null): array
    {
        return $this->decode($this->request($method, $url, $queryParameters, $jsonBody));
    }

    /** @return array<string, mixed> */
    protected function decode(ResponseInterface $response): array
    {
        $decoded = json_decode((string)$response->getBody(), true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, string> $queryParameters
     * @param array<string, mixed>|null $jsonBody
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionProviderException
     */
    protected function request(string $method, string $url, array $queryParameters = [], ?array $jsonBody = null, ?string $rawBody = null, ?string $rawContentType = null, bool $streamBody = false): ResponseInterface
    {
        $options = ['http_errors' => false, 'query' => $queryParameters, 'timeout' => 60, 'stream' => $streamBody];
        if ($jsonBody !== null) {
            $options['json'] = $jsonBody;
        }
        if ($rawBody !== null) {
            $options['body'] = $rawBody;
            $options['headers'] = ['Content-Type' => (string)$rawContentType];
        }
        try {
            $response = $this->httpClient->request($method, $url, $options);
        } catch (GuzzleException $transportFailure) {
            throw new AgentConnectionProviderException('The drive provider did not answer: ' . $transportFailure->getMessage());
        }
        $statusCode = $response->getStatusCode();
        if ($statusCode < 400) {
            return $response;
        }
        $errorJson = json_decode((string)$response->getBody(), true);
        $reason = is_array($errorJson) ? (string)($errorJson['error']['message'] ?? '') : '';
        if (in_array($statusCode, [400, 403, 404, 409, 412], true)) {
            throw AgentConnectionRefusedException::withProviderStatus(sprintf('The drive provider refused (%d): %s', $statusCode, mb_substr($reason, 0, 300)), $statusCode);
        }
        throw AgentConnectionProviderException::withProviderStatus(sprintf('The drive provider failed (%d): %s', $statusCode, mb_substr($reason, 0, 300)), $statusCode);
    }

    /** Creates a folder in `$parentFolderId` (`files.create` with the folder mime type) */
    public function createDriveFolder(string $parentFolderId, string $name): AgentConnectionDriveItem
    {
        return $this->createDriveFileWithoutContent($parentFolderId, $name, 'application/vnd.google-apps.folder');
    }

    /**
     * Creates an empty native document (`files.create` with the Google mime type, no content).
     *
     * @param string $kind AgentConnectionDriveItem::KIND_GOOGLE_DOC, KIND_GOOGLE_SHEET or KIND_GOOGLE_SLIDES
     * @throws AgentConnectionRefusedException
     */
    public function createNativeDocument(string $parentFolderId, string $name, string $kind): AgentConnectionDriveItem
    {
        $mimeType = array_search($kind, AgentConnectionDriveItem::KIND_BY_MIME_TYPE, true);
        if (!is_string($mimeType) || !in_array($kind, [AgentConnectionDriveItem::KIND_GOOGLE_DOC, AgentConnectionDriveItem::KIND_GOOGLE_SHEET, AgentConnectionDriveItem::KIND_GOOGLE_SLIDES], true)) {
            throw new AgentConnectionRefusedException("No native document of the kind $kind is created here (a Google Doc, Sheet or Slides).");
        }
        return $this->createDriveFileWithoutContent($parentFolderId, $name, $mimeType);
    }

    /**
     * Uploads a new binary file with Drive's resumable upload: the session is opened with the metadata, then the
     * stream is sent in chunks ({@see getResumableUploadChunkBytes()}), never as one string.
     *
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionProviderException
     */
    public function uploadNewDriveFile(string $parentFolderId, string $name, \DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent $stepContent): AgentConnectionDriveItem
    {
        $sessionUrl = $this->openResumableUploadSession('POST', static::UPLOAD_URL . 'files', ['name' => $name, 'parents' => [$parentFolderId]], $stepContent);
        return static::toDriveItem($this->sendResumableUploadContent($sessionUrl, $stepContent));
    }

    /**
     * Replaces the content of a binary file with a resumable upload (a new head revision), refused when the head
     * revision read right before is not `$expectedHeadRevisionId`.
     *
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionProviderException
     */
    public function replaceDriveFileContent(string $itemId, \DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent $stepContent, string $expectedHeadRevisionId): AgentConnectionDriveItem
    {
        $driveItem = $this->getDriveItem($itemId);
        if ($driveItem->kind !== AgentConnectionDriveItem::KIND_FILE) {
            throw new AgentConnectionRefusedException(sprintf('"%s" is no binary file: only the content of a binary file is replaced (a native document is edited, a folder has no content).', $driveItem->name));
        }
        if ($driveItem->getRevisionKey() !== $expectedHeadRevisionId) {
            throw new AgentConnectionRefusedException(sprintf('"%s" changed since it was read (revision %s, now %s); read it again.', $driveItem->name, $expectedHeadRevisionId, $driveItem->getRevisionKey()));
        }
        $sessionUrl = $this->openResumableUploadSession('PATCH', static::UPLOAD_URL . 'files/' . rawurlencode($itemId), [], $stepContent);
        return static::toDriveItem($this->sendResumableUploadContent($sessionUrl, $stepContent));
    }

    /** Moves an item into `$newParentFolderId` (`files.update` with addParents / removeParents); already there = unchanged */
    public function moveDriveItem(string $itemId, string $newParentFolderId): AgentConnectionDriveItem
    {
        $driveItem = $this->getDriveItem($itemId);
        if ($driveItem->parentIds === [$newParentFolderId]) {
            return $driveItem;
        }
        $queryParameters = ['addParents' => $newParentFolderId, 'supportsAllDrives' => 'true', 'fields' => static::ITEM_FIELDS];
        $previousParentIds = array_values(array_diff($driveItem->parentIds, [$newParentFolderId]));
        if ($previousParentIds !== []) {
            $queryParameters['removeParents'] = implode(',', $previousParentIds);
        }
        // an empty file resource as the body: a PATCH without a body carries no Content-Length
        return static::toDriveItem($this->decode($this->requestWithOptions('PATCH', static::DRIVE_URL . 'files/' . rawurlencode($itemId), ['query' => $queryParameters, 'json' => new \stdClass()])));
    }

    /** The provider's own copy of a file (`files.copy`) into `$parentFolderId` under `$name` */
    public function copyDriveItem(string $itemId, string $parentFolderId, string $name): AgentConnectionDriveItem
    {
        return static::toDriveItem($this->requestJson('POST', static::DRIVE_URL . 'files/' . rawurlencode($itemId) . '/copy', ['supportsAllDrives' => 'true', 'fields' => static::ITEM_FIELDS], [
            'name' => $name, 'parents' => [$parentFolderId],
        ]));
    }

    public function renameDriveItem(string $itemId, string $newName): AgentConnectionDriveItem
    {
        return static::toDriveItem($this->requestJson('PATCH', static::DRIVE_URL . 'files/' . rawurlencode($itemId), ['supportsAllDrives' => 'true', 'fields' => static::ITEM_FIELDS], ['name' => $newName]));
    }

    /**
     * {@see searchDriveItems()} over the account's own drive (`corpora=user`, no shared drive's items), for a search
     * whose root is the whole My Drive; with filters as {@see searchDriveItemsWithFilters()}. The corpus still holds
     * items others shared with the account: the caller keeps only hits below the My Drive root.
     *
     * @throws AgentConnectionRefusedException
     */
    public function searchDriveItemsInMyDrive(string $query, ?string $pageToken, int $pageSize, ?\DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters = null): AgentConnectionDriveItems
    {
        $clauses = ['trashed = false'];
        if (trim($query) !== '') {
            $escapedQuery = static::escapeQueryValue(trim($query));
            $clauses[] = "(name contains '$escapedQuery' or fullText contains '$escapedQuery')";
        }
        if ($searchFilters !== null && !$searchFilters->isEmpty()) {
            array_push($clauses, ...$searchFilters->toGoogleQueryClauses());
            if ($searchFilters->inFolderId !== null) {
                $clauses[] = $this->buildBelowFolderClause($searchFilters->inFolderId);
            }
        }
        $pageItems = $this->listFiles(implode(' and ', $clauses), $pageToken, $pageSize, null, true);
        if ($searchFilters === null || $searchFilters->isEmpty()) {
            return $pageItems;
        }
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach ($pageItems->getElements() as $driveItem) {
            if ($searchFilters->matchesSize($driveItem->isFolder() ? null : $driveItem->sizeBytes)) {
                $driveItems->add($driveItem);
            }
        }
        $driveItems->nextPageToken = $pageItems->nextPageToken;
        return $driveItems;
    }

    /** {@see searchDriveItems()} over one shared drive (`corpora=drive`, `driveId`) */
    public function searchDriveItemsInSharedDrive(string $sharedDriveId, string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $escapedQuery = static::escapeQueryValue($query);
        return $this->listFiles("trashed = false and (name contains '$escapedQuery' or fullText contains '$escapedQuery')", $pageToken, $pageSize, $sharedDriveId);
    }

    /** The bytes of one chunk of a resumable upload: a multiple of 256 KiB (the provider accepts no other size before the last chunk) */
    protected function getResumableUploadChunkBytes(): int
    {
        return 32 * 262144;
    }

    protected function createDriveFileWithoutContent(string $parentFolderId, string $name, string $mimeType): AgentConnectionDriveItem
    {
        return static::toDriveItem($this->requestJson('POST', static::DRIVE_URL . 'files', ['supportsAllDrives' => 'true', 'fields' => static::ITEM_FIELDS], [
            'name' => $name, 'mimeType' => $mimeType, 'parents' => [$parentFolderId],
        ]));
    }

    /**
     * Opens a resumable upload session (`uploadType=resumable`) with the file's metadata and answers the session URL
     * the content is sent to. A session URL outside the provider's own hosts is never used (the token would follow).
     *
     * @param array<string, mixed> $metadata the file resource of the new file; empty for a content replacement
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionProviderException
     */
    protected function openResumableUploadSession(string $method, string $url, array $metadata, \DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent $stepContent): string
    {
        $response = $this->requestWithOptions($method, $url, [
            'query' => ['uploadType' => 'resumable', 'supportsAllDrives' => 'true', 'fields' => static::ITEM_FIELDS],
            'json' => $metadata === [] ? new \stdClass() : $metadata,
            'headers' => [
                'X-Upload-Content-Type' => $stepContent->contentType !== '' ? $stepContent->contentType : 'application/octet-stream',
                'X-Upload-Content-Length' => (string)$stepContent->sizeBytes,
            ],
        ]);
        $sessionUrl = $response->getHeaderLine('Location');
        $sessionHost = (string)parse_url($sessionUrl, PHP_URL_HOST);
        if (parse_url($sessionUrl, PHP_URL_SCHEME) !== 'https' || ($sessionHost !== 'googleapis.com' && !str_ends_with($sessionHost, '.googleapis.com'))) {
            throw new AgentConnectionProviderException('The drive provider opened no upload session.');
        }
        return $sessionUrl;
    }

    /**
     * Sends the stream to a resumable upload session in chunks (`Content-Range: bytes first-last/total`). The provider
     * answers 308 with the bytes it holds until the last chunk; when it holds fewer than were sent, the upload goes on
     * from there (a seekable stream) or fails.
     *
     * @return array<string, mixed> the file JSON of the finished upload
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionProviderException
     */
    protected function sendResumableUploadContent(string $sessionUrl, \DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent $stepContent): array
    {
        $stream = $stepContent->stream;
        $totalBytes = $stepContent->sizeBytes;
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        if ($totalBytes === 0) {
            return $this->decode($this->requestWithOptions('PUT', $sessionUrl, ['headers' => ['Content-Length' => '0', 'Content-Range' => 'bytes */0'], 'body' => '']));
        }
        $chunkBytes = $this->getResumableUploadChunkBytes();
        $sentBytes = 0;
        while ($sentBytes < $totalBytes) {
            $expectedChunkBytes = min($chunkBytes, $totalBytes - $sentBytes);
            $chunk = '';
            while (strlen($chunk) < $expectedChunkBytes && !$stream->eof()) {
                $readBytes = $stream->read($expectedChunkBytes - strlen($chunk));
                if ($readBytes === '') {
                    break;
                }
                $chunk .= $readBytes;
            }
            if (strlen($chunk) !== $expectedChunkBytes) {
                throw new AgentConnectionRefusedException(sprintf('The content to upload ended after %d of %d bytes; the upload was not finished.', $sentBytes + strlen($chunk), $totalBytes));
            }
            $response = $this->requestWithOptions('PUT', $sessionUrl, [
                'headers' => ['Content-Length' => (string)$expectedChunkBytes, 'Content-Range' => sprintf('bytes %d-%d/%d', $sentBytes, $sentBytes + $expectedChunkBytes - 1, $totalBytes)],
                'body' => $chunk,
                'timeout' => 300,
            ]);
            $sentBytes += $expectedChunkBytes;
            if ($response->getStatusCode() !== 308) {
                if ($sentBytes < $totalBytes) {
                    throw new AgentConnectionProviderException(sprintf('The drive provider ended the upload after %d of %d bytes.', $sentBytes, $totalBytes));
                }
                return $this->decode($response);
            }
            // 308: `Range: bytes=0-<last>` names what the provider holds (absent = nothing)
            $heldBytes = preg_match('/^bytes=0-(\d+)$/', trim($response->getHeaderLine('Range')), $rangeMatch) === 1 ? (int)$rangeMatch[1] + 1 : 0;
            if ($heldBytes !== $sentBytes) {
                if ($heldBytes > $sentBytes || !$stream->isSeekable()) {
                    throw new AgentConnectionProviderException(sprintf('The drive provider holds %d of the %d bytes sent; the upload was not finished.', $heldBytes, $sentBytes));
                }
                $stream->seek($heldBytes);
                $sentBytes = $heldBytes;
            }
        }
        throw new AgentConnectionProviderException('The drive provider did not finish the upload.');
    }

    /**
     * One request with its own Guzzle options (headers, a stream chunk as the body, a JSON object), with the error
     * mapping of {@see request()}. Never follows a redirect: the token would follow it.
     *
     * @param array<string, mixed> $options
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionProviderException
     */
    protected function requestWithOptions(string $method, string $url, array $options): ResponseInterface
    {
        try {
            $response = $this->httpClient->request($method, $url, $options + ['http_errors' => false, 'timeout' => 60, 'allow_redirects' => false]);
        } catch (GuzzleException $transportFailure) {
            throw new AgentConnectionProviderException('The drive provider did not answer: ' . $transportFailure->getMessage());
        }
        $statusCode = $response->getStatusCode();
        if ($statusCode < 400) {
            return $response;
        }
        $errorJson = json_decode((string)$response->getBody(), true);
        $reason = is_array($errorJson) ? (string)($errorJson['error']['message'] ?? '') : '';
        if (in_array($statusCode, [400, 403, 404, 409, 412], true)) {
            throw AgentConnectionRefusedException::withProviderStatus(sprintf('The drive provider refused (%d): %s', $statusCode, mb_substr($reason, 0, 300)), $statusCode);
        }
        throw AgentConnectionProviderException::withProviderStatus(sprintf('The drive provider failed (%d): %s', $statusCode, mb_substr($reason, 0, 300)), $statusCode);
    }

    /**
     * The folders whose name matches, across My Drive and every shared drive (`files.list`, `corpora=allDrives`), for a
     * person who picks roots with the connection's own token. The first page starts with the shared drives themselves
     * whose name matches (`drives.list`; each as a folder item whose id is its drive's id); `nextPageToken` continues
     * the folders.
     *
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionProviderException
     */
    public function searchDriveFolders(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $driveItems = AgentConnectionDriveItems::newInstance();
        $sharedDriveIds = [];
        if ($pageToken === null) {
            foreach ($this->findSharedDrivesByName($query)->getElements() as $sharedDrive) {
                $driveItems->add($sharedDrive);
                $sharedDriveIds[] = $sharedDrive->itemId;
            }
        }
        $escapedQuery = static::escapeQueryValue($query);
        $queryParameters = [
            'q' => "mimeType = 'application/vnd.google-apps.folder' and name contains '$escapedQuery' and trashed = false",
            'corpora' => 'allDrives', 'includeItemsFromAllDrives' => 'true', 'supportsAllDrives' => 'true',
            'pageSize' => (string)max(1, min(1000, $pageSize)),
            'fields' => 'nextPageToken,files(' . static::ITEM_FIELDS . ')',
        ];
        if ($pageToken !== null) {
            $queryParameters['pageToken'] = $pageToken;
        }
        $listJson = $this->requestJson('GET', static::DRIVE_URL . 'files', $queryParameters);
        foreach ((array)($listJson['files'] ?? []) as $fileJson) {
            $folder = static::toDriveItem((array)$fileJson);
            // the root folder of a shared drive already stands in the list as the drive
            if (!in_array($folder->itemId, $sharedDriveIds, true)) {
                $driveItems->add($folder);
            }
        }
        $driveItems->nextPageToken = isset($listJson['nextPageToken']) ? (string)$listJson['nextPageToken'] : null;
        return $driveItems;
    }

    /**
     * The shared drives the token sees whose name contains `$query` (compared here, case-insensitive), each as a folder
     * item with `itemId` = `driveId` = the drive's id. A drive's own capabilities are read here, so `canManageMembers`
     * is the drive's (a file carries none). At most 1000 drives are looked at.
     */
    protected function findSharedDrivesByName(string $query): AgentConnectionDriveItems
    {
        $sharedDrives = AgentConnectionDriveItems::newInstance();
        $drivesPageToken = null;
        for ($pageNumber = 0; $pageNumber < 10; $pageNumber++) {
            $queryParameters = ['pageSize' => '100', 'fields' => 'nextPageToken,drives(id,name,capabilities(canEdit,canComment,canShare,canManageMembers))'];
            if ($drivesPageToken !== null) {
                $queryParameters['pageToken'] = $drivesPageToken;
            }
            $drivesJson = $this->requestJson('GET', static::DRIVE_URL . 'drives', $queryParameters);
            foreach ((array)($drivesJson['drives'] ?? []) as $driveJson) {
                $driveName = (string)($driveJson['name'] ?? '');
                if ($query !== '' && mb_stripos($driveName, $query) === false) {
                    continue;
                }
                $sharedDrive = AgentConnectionDriveItem::newInstance();
                $sharedDrive->itemId = (string)($driveJson['id'] ?? '');
                $sharedDrive->driveId = $sharedDrive->itemId;
                $sharedDrive->name = $driveName;
                $sharedDrive->mimeType = 'application/vnd.google-apps.folder';
                $sharedDrive->kind = AgentConnectionDriveItem::KIND_FOLDER;
                $capabilities = (array)($driveJson['capabilities'] ?? []);
                $sharedDrive->canEdit = !empty($capabilities['canEdit']);
                $sharedDrive->canComment = !empty($capabilities['canComment']);
                $sharedDrive->canShare = !empty($capabilities['canShare']);
                $sharedDrive->canManageMembers = !empty($capabilities['canManageMembers']);
                $sharedDrives->add($sharedDrive);
            }
            $drivesPageToken = isset($drivesJson['nextPageToken']) ? (string)$drivesJson['nextPageToken'] : null;
            if ($drivesPageToken === null) {
                break;
            }
        }
        return $sharedDrives;
    }

    /**
     * The shared drives the token sees (`drives.list` answers only drives the account is a member of), by name (A to
     * Z, any case), each as a folder item with `itemId` = `driveId` = the drive's id and the drive's own capabilities.
     * The provider knows no order for drives, so all of them (at most 1000) are read and the page is cut here:
     * `$pageToken` is the offset of the page, `$pageSize` at most 100. No shared drive: an empty list.
     *
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionProviderException
     */
    public function listSharedDrives(?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $sharedDrives = [];
        foreach ($this->findSharedDrivesByName('')->getElements() as $sharedDrive) {
            $sharedDrives[] = $sharedDrive;
        }
        return static::pageOfSharedDrives($sharedDrives, $pageToken, $pageSize);
    }

    /**
     * One page of shared drives in the order of their names (ties by id), `$pageToken` being the offset.
     *
     * @param AgentConnectionDriveItem[] $sharedDrives
     */
    public static function pageOfSharedDrives(array $sharedDrives, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        usort(
            $sharedDrives,
            static fn (AgentConnectionDriveItem $firstDrive, AgentConnectionDriveItem $secondDrive): int => [mb_strtolower((string)$firstDrive->name), $firstDrive->itemId] <=> [mb_strtolower((string)$secondDrive->name), $secondDrive->itemId]
        );
        $pageOffset = max(0, (int)$pageToken);
        $boundedPageSize = max(1, min(100, $pageSize));
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach (array_slice($sharedDrives, $pageOffset, $boundedPageSize) as $sharedDrive) {
            $driveItems->add($sharedDrive);
        }
        $driveItems->nextPageToken = $pageOffset + $boundedPageSize < count($sharedDrives) ? (string)($pageOffset + $boundedPageSize) : null;
        return $driveItems;
    }

    /**
     * {@see searchDriveFolders()} with filters (drive lane, appended): dates and types as `q` operators, the folder as
     * `'<id>' in parents` over the folders below it (read breadth first, at most
     * {@see \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::MAXIMUM_FOLDERS_BELOW}, else refused).
     * Shared drives come first and only while the filters allow them. No `orderBy` (no fullText term here, kept anyway
     * by {@see listFiles()}'s rule for every new builder).
     *
     * @throws AgentConnectionRefusedException
     */
    public function searchDriveFoldersWithFilters(string $query, ?string $pageToken, int $pageSize, \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters): AgentConnectionDriveItems
    {
        $driveItems = AgentConnectionDriveItems::newInstance();
        $sharedDriveIds = [];
        if ($pageToken === null && $searchFilters->allowsSharedDrives()) {
            foreach ($this->findSharedDrivesByName($query)->getElements() as $sharedDrive) {
                $driveItems->add($sharedDrive);
                $sharedDriveIds[] = $sharedDrive->itemId;
            }
        }
        $wantsFolders = $searchFilters->types === [] || in_array(\DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::TYPE_FOLDER, $searchFilters->types, true);
        if (!$wantsFolders) {
            return $driveItems;
        }
        $clauses = ["mimeType = 'application/vnd.google-apps.folder'", 'trashed = false'];
        if ($query !== '') {
            $clauses[] = "name contains '" . static::escapeQueryValue($query) . "'";
        }
        $dateFilters = new \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters($searchFilters->modifiedFrom, $searchFilters->modifiedTo, $searchFilters->createdFrom, $searchFilters->createdTo);
        array_push($clauses, ...$dateFilters->toGoogleQueryClauses());
        if ($searchFilters->inFolderId !== null) {
            $clauses[] = $this->buildBelowFolderClause($searchFilters->inFolderId);
        }
        $queryParameters = [
            'q' => implode(' and ', $clauses),
            'corpora' => 'allDrives', 'includeItemsFromAllDrives' => 'true', 'supportsAllDrives' => 'true',
            'pageSize' => (string)max(1, min(1000, $pageSize)),
            'fields' => 'nextPageToken,files(' . static::ITEM_FIELDS . ')',
        ];
        if ($pageToken !== null) {
            $queryParameters['pageToken'] = $pageToken;
        }
        $listJson = $this->requestJson('GET', static::DRIVE_URL . 'files', $queryParameters);
        foreach ((array)($listJson['files'] ?? []) as $fileJson) {
            $folder = static::toDriveItem((array)$fileJson);
            if (!in_array($folder->itemId, $sharedDriveIds, true)) {
                $driveItems->add($folder);
            }
        }
        $driveItems->nextPageToken = isset($listJson['nextPageToken']) ? (string)$listJson['nextPageToken'] : null;
        return $driveItems;
    }

    /**
     * `('<a>' in parents or '<b>' in parents …)` over a folder and every folder below it (the provider's `in parents`
     * matches direct parents only).
     *
     * @throws AgentConnectionRefusedException when the tree holds more folders than a query takes
     */
    public function buildBelowFolderClause(string $folderId): string
    {
        $folderIds = [$folderId];
        $pendingFolderIds = [$folderId];
        $maximumFolders = \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters::MAXIMUM_FOLDERS_BELOW;
        while ($pendingFolderIds !== []) {
            $parentClauses = array_map(static fn(string $pendingFolderId): string => "'" . static::escapeQueryValue($pendingFolderId) . "' in parents", $pendingFolderIds);
            $pendingFolderIds = [];
            $childPageToken = null;
            do {
                $queryParameters = [
                    'q' => "mimeType = 'application/vnd.google-apps.folder' and trashed = false and (" . implode(' or ', $parentClauses) . ')',
                    'corpora' => 'allDrives', 'includeItemsFromAllDrives' => 'true', 'supportsAllDrives' => 'true',
                    'pageSize' => '1000', 'fields' => 'nextPageToken,files(id)',
                ];
                if ($childPageToken !== null) {
                    $queryParameters['pageToken'] = $childPageToken;
                }
                $childrenJson = $this->requestJson('GET', static::DRIVE_URL . 'files', $queryParameters);
                foreach ((array)($childrenJson['files'] ?? []) as $childJson) {
                    $childId = (string)($childJson['id'] ?? '');
                    if ($childId === '' || in_array($childId, $folderIds, true)) {
                        continue;
                    }
                    $folderIds[] = $childId;
                    $pendingFolderIds[] = $childId;
                    if (count($folderIds) > $maximumFolders) {
                        throw new AgentConnectionRefusedException(sprintf('The folder holds more than %d folders below it; search inside one of them.', $maximumFolders));
                    }
                }
                $childPageToken = isset($childrenJson['nextPageToken']) ? (string)$childrenJson['nextPageToken'] : null;
            } while ($childPageToken !== null);
        }
        return '(' . implode(' or ', array_map(static fn(string $belowFolderId): string => "'" . static::escapeQueryValue($belowFolderId) . "' in parents", $folderIds)) . ')';
    }

    /**
     * {@see searchDriveItems()} / {@see searchDriveItemsInSharedDrive()} with the one filter set (drive lane, appended):
     * words in name or full text (optional when a filter is set), dates and types as `q` operators, the folder over the
     * tree below it; size is applied to the provider's page (no `q` operator), so a page may hold fewer hits than asked
     * while `nextPageToken` goes on. `orderBy` follows {@see listFiles()} (never with a fullText term).
     *
     * @throws AgentConnectionRefusedException
     */
    public function searchDriveItemsWithFilters(string $query, ?string $pageToken, int $pageSize, \DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters $searchFilters, ?string $sharedDriveId = null): AgentConnectionDriveItems
    {
        $clauses = ['trashed = false'];
        if (trim($query) !== '') {
            $escapedQuery = static::escapeQueryValue(trim($query));
            $clauses[] = "(name contains '$escapedQuery' or fullText contains '$escapedQuery')";
        }
        array_push($clauses, ...$searchFilters->toGoogleQueryClauses());
        if ($searchFilters->inFolderId !== null) {
            $clauses[] = $this->buildBelowFolderClause($searchFilters->inFolderId);
        }
        $pageItems = $this->listFiles(implode(' and ', $clauses), $pageToken, $pageSize, $sharedDriveId);
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach ($pageItems->getElements() as $driveItem) {
            if ($searchFilters->matchesSize($driveItem->isFolder() ? null : $driveItem->sizeBytes)) {
                $driveItems->add($driveItem);
            }
        }
        $driveItems->nextPageToken = $pageItems->nextPageToken;
        return $driveItems;
    }
}
