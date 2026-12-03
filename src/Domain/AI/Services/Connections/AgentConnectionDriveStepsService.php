<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveFolderPaths;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDocumentEditRequests;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSheetRange;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionStepContent;
use DDD\Domain\AI\Listeners\Connections\AgentConnectionDriveItemWrittenListener;
use DDD\Domain\AI\Listeners\Connections\AgentConnectionStepContentSource;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\CopyingDriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Services\Connections\Adapters\GoogleDocumentsAgentConnectionAdapter;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * Executes the drive and native-document writes of capability FILES from their stored step arguments (`stepKind` plus
 * its fields): the one place such a write reaches an adapter, for a direct step and an approved request alike
 * ({@see AgentConnectionOperationsService::executeStep()}). Before it writes, the item is checked again against the roots
 * of the acting account's reach (a root may have been taken back meanwhile), and a Sheets range is read again and
 * compared with what the agent read (a difference refuses). Docs and Slides writes are locked on the read revision.
 *
 * The file steps (new folder, upload, new content, new native document, move, rename, trash) check the item AND the
 * target folder against the roots; a released root itself is never moved or trashed. An upload carries a
 * `contentReference`, never bytes: an {@see AgentConnectionStepContentSource} opens them right before the write, and
 * the adapter streams them.
 */
class AgentConnectionDriveStepsService
{
    public const string STEP_EDIT_DOC = 'EDIT_DOC';
    public const string STEP_EDIT_SLIDES = 'EDIT_SLIDES';
    public const string STEP_UPDATE_SHEET = 'UPDATE_SHEET';
    public const string STEP_APPEND_SHEET = 'APPEND_SHEET';
    public const string STEP_COMMENT = 'COMMENT';
    public const string STEP_REPLY = 'REPLY';
    public const string STEP_RESOLVE = 'RESOLVE';
    public const string STEP_TRASH = 'TRASH';
    /** @var string a new folder `fileName` in `parentFolderId` */
    public const string STEP_CREATE_FOLDER = 'CREATE_FOLDER';
    /** @var string a new binary file `fileName` in `parentFolderId` with the bytes of `contentReference` */
    public const string STEP_UPLOAD = 'UPLOAD';
    /** @var string new content (`contentReference`) for the binary file `itemId`, locked on `requiredRevisionId` */
    public const string STEP_REPLACE_CONTENT = 'REPLACE_CONTENT';
    /** @var string a new empty native document `fileName` of `documentKind` in `parentFolderId` */
    public const string STEP_CREATE_DOCUMENT = 'CREATE_DOCUMENT';
    /** @var string `itemId` moves into `parentFolderId` */
    public const string STEP_MOVE = 'MOVE';
    /** @var string `itemId` gets the name `fileName` */
    public const string STEP_RENAME = 'RENAME';

    /**
     * @var string a copy of many files into `parentFolderId` with their folder structure (`copyPartsJson`), ONE step
     * and so one approval for the whole copy; each part is checked and written on its own and refused on its own; a
     * part with `isFolder` makes an (empty) folder of the source
     */
    public const string STEP_COPY_BATCH = 'COPY_BATCH';

    /** @var int Parts one batch copy takes */
    public const int MAXIMUM_COPY_PARTS = 50;

    public const array STEPS = [
        self::STEP_EDIT_DOC, self::STEP_EDIT_SLIDES, self::STEP_UPDATE_SHEET, self::STEP_APPEND_SHEET,
        self::STEP_COMMENT, self::STEP_REPLY, self::STEP_RESOLVE, self::STEP_TRASH,
        self::STEP_CREATE_FOLDER, self::STEP_UPLOAD, self::STEP_REPLACE_CONTENT, self::STEP_CREATE_DOCUMENT,
        self::STEP_MOVE, self::STEP_RENAME, self::STEP_COPY_BATCH,
    ];

    /** @var string[] steps that create an item in a folder: they work on no existing item */
    public const array STEPS_CREATING_IN_FOLDER = [self::STEP_CREATE_FOLDER, self::STEP_UPLOAD, self::STEP_CREATE_DOCUMENT, self::STEP_COPY_BATCH];

    /** @var string[] steps with a target folder (`parentFolderId`), which must lie inside the roots like the item */
    public const array STEPS_WITH_TARGET_FOLDER = [self::STEP_CREATE_FOLDER, self::STEP_UPLOAD, self::STEP_CREATE_DOCUMENT, self::STEP_MOVE, self::STEP_COPY_BATCH];

    /** @var string[] steps a released root itself never takes (its content does) */
    public const array STEPS_REFUSED_FOR_A_ROOT = [self::STEP_MOVE, self::STEP_TRASH];

    /**
     * @var array<string, string> the operation the file steps run as (the level is asked for the operation, so a step
     * under another operation is refused): a create needs the write level, a trash the delete level
     */
    public const array OPERATION_BY_STEP = [
        self::STEP_CREATE_FOLDER => AgentConnectionAction::OPERATION_CREATE,
        self::STEP_UPLOAD => AgentConnectionAction::OPERATION_CREATE,
        self::STEP_COPY_BATCH => AgentConnectionAction::OPERATION_CREATE,
        self::STEP_CREATE_DOCUMENT => AgentConnectionAction::OPERATION_CREATE,
        self::STEP_REPLACE_CONTENT => AgentConnectionAction::OPERATION_UPDATE,
        self::STEP_MOVE => AgentConnectionAction::OPERATION_UPDATE,
        self::STEP_RENAME => AgentConnectionAction::OPERATION_UPDATE,
    ];

    public const string ROOT_NOT_MOVED_OR_TRASHED = 'A released root cannot be moved or trashed here; change the roots in the connection settings.';

    /** @var iterable<AgentConnectionStepContentSource> */
    protected iterable $stepContentSources = [];

    /** @param iterable<AgentConnectionStepContentSource> $stepContentSources */
    #[Required]
    public function setStepContentSources(
        #[AutowireIterator(AgentConnectionStepContentSource::TAG)]
        iterable $stepContentSources
    ): void {
        $this->stepContentSources = $stepContentSources;
    }

    /** @var string[] The steps whose written item the {@see AgentConnectionDriveItemWrittenListener}s are told about */
    public const array STEPS_TOLD_TO_LISTENERS = [self::STEP_RENAME, self::STEP_MOVE, self::STEP_TRASH];

    /** @var iterable<AgentConnectionDriveItemWrittenListener> */
    protected iterable $driveItemWrittenListeners = [];

    /** @param iterable<AgentConnectionDriveItemWrittenListener> $driveItemWrittenListeners */
    #[Required]
    public function setDriveItemWrittenListeners(
        #[AutowireIterator(AgentConnectionDriveItemWrittenListener::TAG)]
        iterable $driveItemWrittenListeners
    ): void {
        $this->driveItemWrittenListeners = $driveItemWrittenListeners;
    }

    /** The operation (AgentConnectionAction::OPERATION_*) a caller builds a file step with; DELETE for a trash */
    public static function operationOfStep(string $stepKind): ?string
    {
        return $stepKind === static::STEP_TRASH ? AgentConnectionAction::OPERATION_DELETE : (static::OPERATION_BY_STEP[$stepKind] ?? null);
    }

    public static function isDriveStep(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return $agentConnectionOperation->capability === AgentConnectionPermission::CAPABILITY_FILES
            && in_array($agentConnectionOperation->stepArguments->stepKind, static::STEPS, true);
    }

    /** @throws AgentConnectionRefusedException */
    public function executeStep(AgentConnectionOperation $agentConnectionOperation): AgentConnectionSendResult
    {
        $stepArguments = $agentConnectionOperation->stepArguments;
        $stepKind = $stepArguments->stepKind;
        $itemId = (string)$stepArguments->itemId;
        $targetFolderId = (string)$stepArguments->parentFolderId;
        $agentConnection = $agentConnectionOperation->agentConnection;
        $adapter = $this->getAdapterOfConnection($agentConnection);
        if (!$adapter instanceof DriveAgentConnectionAdapter || !$adapter instanceof GoogleDocumentsAgentConnectionAdapter) {
            throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" cannot do $stepKind.");
        }
        $operationOfStep = static::operationOfStep($stepKind);
        if ($operationOfStep !== null && $agentConnectionOperation->operation !== $operationOfStep) {
            throw new AgentConnectionRefusedException("The drive step $stepKind runs as $operationOfStep, not as {$agentConnectionOperation->operation}.");
        }
        // roots right before the write: the item (every step but a create) and the target folder, both with the
        // access of the operation's reach
        if ($itemId !== '' || !in_array($stepKind, static::STEPS_CREATING_IN_FOLDER, true)) {
            $this->requireStillInsideRoots($agentConnectionOperation, $adapter, $itemId);
        }
        if ($targetFolderId !== '' || in_array($stepKind, static::STEPS_WITH_TARGET_FOLDER, true)) {
            $this->requireTargetFolderInsideRoots($agentConnectionOperation, $adapter, $targetFolderId);
        }
        if (in_array($stepKind, static::STEPS_REFUSED_FOR_A_ROOT, true) && $this->isRootOfReach($agentConnectionOperation, $itemId)) {
            throw new AgentConnectionRefusedException(static::ROOT_NOT_MOVED_OR_TRASHED);
        }
        if (in_array($stepKind, static::STEPS_TOLD_TO_LISTENERS, true)) {
            return $this->runStepToldToListeners($agentConnectionOperation, $adapter, $stepKind, $itemId, $targetFolderId);
        }
        return match ($stepKind) {
            static::STEP_CREATE_FOLDER => $this->toSendResult($adapter->createDriveFolder($targetFolderId, $this->requireItemName($stepArguments))),
            static::STEP_UPLOAD => $this->toSendResult($this->uploadNewFile($agentConnectionOperation, $adapter, $targetFolderId)),
            static::STEP_COPY_BATCH => $this->copyBatch($agentConnectionOperation, $adapter, $targetFolderId),
            static::STEP_REPLACE_CONTENT => $this->toSendResult($this->replaceFileContent($agentConnectionOperation, $adapter, $itemId)),
            static::STEP_CREATE_DOCUMENT => $this->createDocumentWithContent($adapter, $targetFolderId, $stepArguments),
            static::STEP_EDIT_DOC => $adapter->editGoogleDoc($this->buildEditRequests($stepArguments)),
            static::STEP_EDIT_SLIDES => $adapter->editSlides($this->buildEditRequests($stepArguments)),
            static::STEP_UPDATE_SHEET => $this->updateSheetRangeUnchangedSinceRead($adapter, $itemId, $stepArguments),
            static::STEP_APPEND_SHEET => $adapter->appendSheetRows($itemId, $this->buildSheetRange($stepArguments)),
            static::STEP_COMMENT => $adapter->createComment($itemId, (string)$stepArguments->commentContent, $stepArguments->quotedText),
            static::STEP_REPLY => $adapter->replyToComment($itemId, (string)$stepArguments->commentId, (string)$stepArguments->commentContent),
            static::STEP_RESOLVE => $adapter->resolveComment($itemId, (string)$stepArguments->commentId),
            default => throw new AgentConnectionRefusedException("Unknown drive step $stepKind."),
        };
    }

    /**
     * A rename, move or trash at the provider, then every {@see AgentConnectionDriveItemWrittenListener} is told the
     * item as the provider answered (a mirror follows at once).
     */
    protected function runStepToldToListeners(AgentConnectionOperation $agentConnectionOperation, DriveAgentConnectionAdapter $adapter, string $stepKind, string $itemId, string $targetFolderId): AgentConnectionSendResult
    {
        $writtenItem = null;
        if ($stepKind === static::STEP_TRASH) {
            $sendResult = $adapter->trashDriveItem($itemId);
        } else {
            $writtenItem = $stepKind === static::STEP_MOVE
                ? $adapter->moveDriveItem($itemId, $targetFolderId)
                : $adapter->renameDriveItem($itemId, $this->requireItemName($agentConnectionOperation->stepArguments));
            $sendResult = $this->toSendResult($writtenItem);
        }
        foreach ($this->driveItemWrittenListeners as $driveItemWrittenListener) {
            $driveItemWrittenListener->onDriveItemWritten($agentConnectionOperation, $stepKind, $itemId, $writtenItem);
        }
        return $sendResult;
    }

    protected function requireStillInsideRoots(AgentConnectionOperation $agentConnectionOperation, DriveAgentConnectionAdapter $driveAdapter, string $itemId): void
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        $agentConnectionAccess = $this->requireAccessOfOperation($agentConnectionOperation);
        $this->getDriveScopeService()->requireItemInsideRoots($driveAdapter, $agentConnection, $agentConnectionAccess, $itemId);
    }

    /**
     * The folder a create or a move writes into must be a folder inside the roots of the reach (a root itself is a
     * valid target).
     *
     * @throws AgentConnectionRefusedException
     */
    protected function requireTargetFolderInsideRoots(AgentConnectionOperation $agentConnectionOperation, DriveAgentConnectionAdapter $driveAdapter, string $targetFolderId): void
    {
        if ($targetFolderId === '') {
            throw new AgentConnectionRefusedException("The drive step {$agentConnectionOperation->stepArguments->stepKind} needs the folder it writes into.");
        }
        $agentConnection = $agentConnectionOperation->agentConnection;
        $targetFolder = $this->getDriveScopeService()->requireItemInsideRoots($driveAdapter, $agentConnection, $this->requireAccessOfOperation($agentConnectionOperation), $targetFolderId);
        if (!$targetFolder->isFolder()) {
            throw new AgentConnectionRefusedException(sprintf('"%s" is no folder; nothing was written.', $targetFolder->name));
        }
    }

    /** Whether the item IS a root of the reach (inside by definition, but never moved or trashed) */
    protected function isRootOfReach(AgentConnectionOperation $agentConnectionOperation, string $itemId): bool
    {
        return in_array($itemId, $this->getDriveScopeService()->findRootIds($agentConnectionOperation->agentConnection, $this->requireAccessOfOperation($agentConnectionOperation)), true);
    }

    /**
     * How the acting account reaches the connection for files right now, with the operation's reach (a release may
     * have been taken back since the step was built).
     *
     * @throws AgentConnectionRefusedException
     */
    protected function requireAccessOfOperation(AgentConnectionOperation $agentConnectionOperation): AgentConnectionAccess
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        $agentConnectionAccess = $this->getAgentConnectionsService()->getAccessOfAccount($agentConnection, (int)$agentConnectionOperation->actingAccountId, $agentConnectionOperation->getReach(), AgentConnectionPermission::CAPABILITY_FILES);
        if ($agentConnectionAccess === null) {
            throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" is no longer released for this account.");
        }
        return $agentConnectionAccess;
    }

    /**
     * @throws AgentConnectionRefusedException
     */
    protected function uploadNewFile(AgentConnectionOperation $agentConnectionOperation, DriveAgentConnectionAdapter $driveAdapter, string $targetFolderId): AgentConnectionDriveItem
    {
        $fileName = $this->requireItemName($agentConnectionOperation->stepArguments);
        $stepContent = $this->openStepContent($agentConnectionOperation);
        try {
            return $driveAdapter->uploadNewDriveFile($targetFolderId, $fileName, $stepContent);
        } finally {
            $stepContent->stream->close();
        }
    }

    /**
     * New content for a binary file, locked on the revision it was read at (the adapter reads the head revision again).
     *
     * @throws AgentConnectionRefusedException
     */
    protected function replaceFileContent(AgentConnectionOperation $agentConnectionOperation, DriveAgentConnectionAdapter $driveAdapter, string $itemId): AgentConnectionDriveItem
    {
        $requiredRevisionId = (string)$agentConnectionOperation->stepArguments->requiredRevisionId;
        if ($requiredRevisionId === '') {
            throw new AgentConnectionRefusedException('A content replacement needs the revision the file was read at.');
        }
        $stepContent = $this->openStepContent($agentConnectionOperation);
        try {
            return $driveAdapter->replaceDriveFileContent($itemId, $stepContent, $requiredRevisionId);
        } finally {
            $stepContent->stream->close();
        }
    }

    /**
     * Opens the bytes of the step's `contentReference` through the first registered source that supports it; the
     * source refuses bytes that are not released or not readable for this operation.
     *
     * @throws AgentConnectionRefusedException
     */
    protected function openStepContent(AgentConnectionOperation $agentConnectionOperation): AgentConnectionStepContent
    {
        $contentReference = trim((string)$agentConnectionOperation->stepArguments->contentReference);
        if ($contentReference === '') {
            throw new AgentConnectionRefusedException('An upload needs the content it sends (contentReference).');
        }
        foreach ($this->stepContentSources as $stepContentSource) {
            if ($stepContentSource->supportsStepContentReference($contentReference)) {
                return $stepContentSource->openStepContent($contentReference, $agentConnectionOperation);
            }
        }
        throw new AgentConnectionRefusedException("No content source knows \"$contentReference\"; nothing was uploaded.");
    }

    /** @throws AgentConnectionRefusedException */
    protected function requireItemName(AgentConnectionStepArguments $stepArguments): string
    {
        $itemName = trim((string)$stepArguments->fileName);
        if ($itemName === '' || mb_strlen($itemName) > 255) {
            throw new AgentConnectionRefusedException('The step needs a name of 1 to 255 characters (fileName).');
        }
        return $itemName;
    }

    /**
     * A new Google Doc, Sheet or Slides file in the target folder, filled in the same approved step: a sheet with
     * `rowsJson` (from A1), a doc with `fileText`. The content is part of what the person approved.
     */
    protected function createDocumentWithContent(DriveAgentConnectionAdapter&GoogleDocumentsAgentConnectionAdapter $adapter, string $targetFolderId, AgentConnectionStepArguments $stepArguments): AgentConnectionSendResult
    {
        $documentKind = (string)$stepArguments->documentKind;
        $driveItem = $adapter->createNativeDocument($targetFolderId, $this->requireItemName($stepArguments), $documentKind);
        if ($documentKind === AgentConnectionDriveItem::KIND_GOOGLE_SHEET && trim((string)$stepArguments->rowsJson) !== '') {
            $sheetRange = $this->buildSheetRange($stepArguments);
            $sheetRange->range = $sheetRange->range !== '' ? $sheetRange->range : 'A1';
            $adapter->updateSheetRange($driveItem->itemId, $sheetRange);
        } elseif ($documentKind === AgentConnectionDriveItem::KIND_GOOGLE_DOC && trim((string)$stepArguments->fileText) !== '') {
            $documentEditRequests = AgentConnectionDocumentEditRequests::newInstance();
            $documentEditRequests->documentId = $driveItem->itemId;
            $documentEditRequests->requiredRevisionId = $driveItem->getRevisionKey() !== '' ? $driveItem->getRevisionKey() : '1';
            $documentEditRequests->providerRequestsJson = (string)json_encode([['insertText' => ['location' => ['index' => 1], 'text' => (string)$stepArguments->fileText]]], JSON_UNESCAPED_UNICODE);
            $adapter->editGoogleDoc($documentEditRequests);
        }
        return $this->toSendResult($driveItem);
    }

    /** The result of a file step: the item's id and the revision the step left it at */
    /**
     * The batch copy: every part on its own, in the order of the plan. A part's folder below the target is created
     * when missing (and reused by the next part); a name taken in its folder is refused, never overwritten. A folder
     * part (`isFolder`, an empty folder of the source) is made, or found when a folder of that name lies there
     * (`folderLines`); a file of that name refuses it. A source of
     * this connection is checked against the roots and its revision of the plan (moved since → refused), then copied
     * by the provider where the adapter can ({@see CopyingDriveAgentConnectionAdapter}), else downloaded and uploaded.
     * Bytes from elsewhere come as a `contentReference` (the snapshot the owner approved).
     *
     * @throws AgentConnectionRefusedException parts that are no list, too many parts
     */
    protected function copyBatch(AgentConnectionOperation $agentConnectionOperation, DriveAgentConnectionAdapter $driveAdapter, string $targetFolderId): AgentConnectionSendResult
    {
        $copyParts = json_decode((string)$agentConnectionOperation->stepArguments->copyPartsJson, true);
        if (!is_array($copyParts) || $copyParts === [] || !array_is_list($copyParts)) {
            throw new AgentConnectionRefusedException('A batch copy needs its parts (copyPartsJson).');
        }
        if (count($copyParts) > static::MAXIMUM_COPY_PARTS) {
            throw new AgentConnectionRefusedException(sprintf('A batch copy takes at most %d files.', static::MAXIMUM_COPY_PARTS));
        }
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = $targetFolderId;
        $agentConnectionDriveFolderPaths = AgentConnectionDriveFolderPaths::ofTargetFolder($targetFolderId);
        foreach ($copyParts as $copyPart) {
            $name = trim((string)($copyPart['name'] ?? ''));
            $folderPath = trim((string)($copyPart['folderPath'] ?? ''), '/');
            $partPath = ($folderPath !== '' ? $folderPath . '/' : '') . $name;
            try {
                if ($name === '' || str_contains($name, '/')) {
                    throw new AgentConnectionRefusedException('no valid file name');
                }
                if (($copyPart['isFolder'] ?? false) === true) {
                    $sendResult->folderLines[] = $partPath . '/ → ' . $this->findOrCreateFolderPath($driveAdapter, $agentConnectionDriveFolderPaths, $partPath);
                    continue;
                }
                $folderId = $this->findOrCreateFolderPath($driveAdapter, $agentConnectionDriveFolderPaths, $folderPath);
                if ($this->findChildByName($driveAdapter, $folderId, $name) !== null) {
                    throw new AgentConnectionRefusedException('a file of this name lies there already; nothing was overwritten');
                }
                $writtenItem = $this->copyPart($agentConnectionOperation, $driveAdapter, $copyPart, $folderId, $name);
                $sendResult->writtenLines[] = $partPath . ' → ' . $writtenItem->itemId;
            } catch (AgentConnectionRefusedException|AgentConnectionProviderException $partRefusal) {
                $sendResult->refusedLines[] = $partPath . ': ' . $partRefusal->getMessage();
            }
        }
        return $sendResult;
    }

    /** @param array<string, mixed> $copyPart */
    protected function copyPart(AgentConnectionOperation $agentConnectionOperation, DriveAgentConnectionAdapter $driveAdapter, array $copyPart, string $folderId, string $name): AgentConnectionDriveItem
    {
        $sourceItemId = trim((string)($copyPart['sourceItemId'] ?? ''));
        if ($sourceItemId === '') {
            $partOperation = clone $agentConnectionOperation;
            $partOperation->stepArguments = clone $agentConnectionOperation->stepArguments;
            $partOperation->stepArguments->contentReference = (string)($copyPart['contentReference'] ?? '');
            $stepContent = $this->openStepContent($partOperation);
            try {
                return $driveAdapter->uploadNewDriveFile($folderId, $name, $stepContent);
            } finally {
                $stepContent->stream->close();
            }
        }
        $sourceItem = $this->getDriveScopeService()->requireItemInsideRoots($driveAdapter, $agentConnectionOperation->agentConnection, $this->requireAccessOfOperation($agentConnectionOperation), $sourceItemId);
        $sourceRevisionId = (string)($copyPart['sourceRevisionId'] ?? '');
        if ($sourceRevisionId !== '' && $sourceItem->getRevisionKey() !== $sourceRevisionId) {
            throw new AgentConnectionRefusedException('the source changed since the copy was asked; read it again');
        }
        if ($sourceItem->isFolder()) {
            throw new AgentConnectionRefusedException('a folder is copied by its files');
        }
        if ($driveAdapter instanceof CopyingDriveAgentConnectionAdapter) {
            return $driveAdapter->copyDriveItem($sourceItemId, $folderId, $name);
        }
        if ($sourceItem->isNativeDocument()) {
            throw new AgentConnectionRefusedException('a native document is copied only by the provider itself, which this connection cannot');
        }
        $driveDownload = $driveAdapter->downloadDriveItem($sourceItemId, null, static::MAXIMUM_DOWNLOAD_BYTES);
        $stepContent = new AgentConnectionStepContent(\GuzzleHttp\Psr7\Utils::streamFor((string)$driveDownload->content), strlen((string)$driveDownload->content), (string)($driveDownload->contentType ?? 'application/octet-stream'));
        try {
            return $driveAdapter->uploadNewDriveFile($folderId, $name, $stepContent);
        } finally {
            $stepContent->stream->close();
        }
    }

    /** @var int A part copied by download and upload: at most these bytes */
    public const int MAXIMUM_DOWNLOAD_BYTES = 100 * 1048576;

    /** The folder at that path below the target, found or made; remembered in the batch's folder paths */
    protected function findOrCreateFolderPath(DriveAgentConnectionAdapter $driveAdapter, AgentConnectionDriveFolderPaths $agentConnectionDriveFolderPaths, string $folderPath): string
    {
        $knownFolderId = $agentConnectionDriveFolderPaths->findFolderId($folderPath);
        if ($knownFolderId !== null) {
            return $knownFolderId;
        }
        $parentPath = str_contains($folderPath, '/') ? substr($folderPath, 0, (int)strrpos($folderPath, '/')) : '';
        $folderName = basename($folderPath);
        $parentFolderId = $this->findOrCreateFolderPath($driveAdapter, $agentConnectionDriveFolderPaths, $parentPath);
        $existingItem = $this->findChildByName($driveAdapter, $parentFolderId, $folderName);
        if ($existingItem !== null && !$existingItem->isFolder()) {
            throw new AgentConnectionRefusedException(sprintf('"%s" is a file, not a folder', $folderPath));
        }
        $folderId = $existingItem?->itemId ?? $driveAdapter->createDriveFolder($parentFolderId, $folderName)->itemId;
        $agentConnectionDriveFolderPaths->rememberFolderId($folderPath, $folderId);
        return $folderId;
    }

    protected function findChildByName(DriveAgentConnectionAdapter $driveAdapter, string $folderId, string $name): ?AgentConnectionDriveItem
    {
        $pageToken = null;
        do {
            $driveItems = $driveAdapter->listFolderChildren($folderId, $pageToken, 200);
            foreach ($driveItems->getElements() as $driveItem) {
                if ($driveItem->name === $name && !$driveItem->isTrashed) {
                    return $driveItem;
                }
            }
            $pageToken = $driveItems->nextPageToken ?? null;
        } while ($pageToken !== null && $pageToken !== '');
        return null;
    }

    protected function toSendResult(AgentConnectionDriveItem $driveItem): AgentConnectionSendResult
    {
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = $driveItem->itemId;
        $sendResult->revisionId = $driveItem->getRevisionKey() !== '' ? $driveItem->getRevisionKey() : null;
        return $sendResult;
    }

    /** @throws AgentConnectionRefusedException */
    protected function getAdapterOfConnection(AgentConnection $agentConnection): AgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        return $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getDriveScopeService(): AgentConnectionDriveScopeService
    {
        /** @var AgentConnectionDriveScopeService $agentConnectionDriveScopeService */
        $agentConnectionDriveScopeService = DDDService::instance()->getService(AgentConnectionDriveScopeService::class);
        return $agentConnectionDriveScopeService;
    }

    /** A Sheets write: the range is read again; when its typed values differ from what the agent read, the write is refused */
    protected function updateSheetRangeUnchangedSinceRead(GoogleDocumentsAgentConnectionAdapter $documentsAdapter, string $spreadsheetId, AgentConnectionStepArguments $stepArguments): AgentConnectionSendResult
    {
        $sheetRange = $this->buildSheetRange($stepArguments);
        $currentRange = $documentsAdapter->readSheetRange($spreadsheetId, $sheetRange->range);
        $readFingerprint = (string)$stepArguments->readFingerprint;
        if ($readFingerprint === '' || !hash_equals($readFingerprint, $currentRange->getFingerprint())) {
            throw new AgentConnectionRefusedException(sprintf('The range %s changed since it was read; read it again (readSheetRange) and show the change.', $sheetRange->range));
        }
        return $documentsAdapter->updateSheetRange($spreadsheetId, $sheetRange);
    }

    protected function buildEditRequests(AgentConnectionStepArguments $stepArguments): AgentConnectionDocumentEditRequests
    {
        $documentEditRequests = AgentConnectionDocumentEditRequests::newInstance();
        $documentEditRequests->documentId = (string)$stepArguments->itemId;
        $documentEditRequests->requiredRevisionId = (string)$stepArguments->requiredRevisionId;
        $documentEditRequests->providerRequestsJson = (string)$stepArguments->providerRequestsJson;
        if ($documentEditRequests->requiredRevisionId === '') {
            throw new AgentConnectionRefusedException('An edit needs the revision it was read at.');
        }
        return $documentEditRequests;
    }

    protected function buildSheetRange(AgentConnectionStepArguments $stepArguments): AgentConnectionSheetRange
    {
        $sheetRange = AgentConnectionSheetRange::newInstance();
        $sheetRange->range = (string)$stepArguments->range;
        $sheetRange->rows = array_values((array)json_decode((string)$stepArguments->rowsJson, true));
        return $sheetRange;
    }
}
