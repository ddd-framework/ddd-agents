<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Drives\AgentDrivePath;
use DDD\Domain\AI\Entities\Drives\AgentDriveSaveResult;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferPart;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferPlan;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\Service;

/**
 * The one transfer primitive behind `copyFiles`: resolves sources and target, expands a
 * folder into its files with the folder structure kept (`Reports/2026/a.pdf` → `<to>/Reports/2026/a.pdf`; an empty
 * folder is made as a folder), builds the plan, and runs it as one store call per target folder. The caller asks the owner ONCE for the whole plan where the
 * target mount needs a consent; the store decides each file (rights, flow rule, revision) and names what it refused.
 * Above the inline cap nothing is started: the refusal names the way out (fewer items, a smaller folder).
 *
 * The caps are host settings (`config/app/AI/drives.php`, read per key): `copyFiles.maxItems`
 * ({@see getMaximumInlineParts()}), `copyFiles.maxTargets` ({@see getMaximumCopyTargets()}),
 * `copyFiles.maxFolderDepth` ({@see getMaximumFolderDepth()}); the constants are their defaults.
 */
class AgentFileTransfersService extends Service
{
    /** @var int Files and empty folders one call copies inline when `copyFiles.maxItems` is not set */
    public const int MAXIMUM_INLINE_PARTS = 200;

    /** @var int Targets one `copyFiles` call takes (`copies`) when `copyFiles.maxTargets` is not set; the item cap holds over all of them */
    public const int MAXIMUM_COPY_TARGETS = 10;

    /** @var int Folder levels an expansion walks down when `copyFiles.maxFolderDepth` is not set */
    public const int MAXIMUM_FOLDER_DEPTH = 12;

    /** @var int Entries per listing page of an expansion */
    public const int LISTING_PAGE_SIZE = 500;

    /** Files and empty folders one `copyFiles` call copies over all its targets: `AI.drives.copyFiles.maxItems` */
    public function getMaximumInlineParts(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::COPY_FILES_MAX_ITEMS, static::MAXIMUM_INLINE_PARTS);
    }

    /** Targets one `copyFiles` call takes (`copies`): `AI.drives.copyFiles.maxTargets` */
    public function getMaximumCopyTargets(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::COPY_FILES_MAX_TARGETS, static::MAXIMUM_COPY_TARGETS);
    }

    /** Folder levels a folder expansion walks down: `AI.drives.copyFiles.maxFolderDepth` */
    public function getMaximumFolderDepth(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::COPY_FILES_MAX_FOLDER_DEPTH, static::MAXIMUM_FOLDER_DEPTH);
    }

    /** @var int Files above which a copy goes to a background job when `copyFiles.backgroundAboveItems` is not set */
    public const int BACKGROUND_ABOVE_ITEMS = 5;

    /** @var int The limit of a background copy in seconds when `copyFiles.backgroundLimitSeconds` is not set */
    public const int BACKGROUND_LIMIT_SECONDS = 1800;

    /**
     * Files (and empty folders) above which `copyFiles` hands the copying into our drive spaces to a background job:
     * `AI.drives.copyFiles.backgroundAboveItems`; 0 = never (every copy runs in the turn)
     */
    public function getBackgroundAboveItems(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::COPY_FILES_BACKGROUND_ABOVE_ITEMS, static::BACKGROUND_ABOVE_ITEMS, 0);
    }

    /** The limit of a background copy in seconds: `AI.drives.copyFiles.backgroundLimitSeconds` (at least 60) */
    public function getBackgroundLimitSeconds(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::COPY_FILES_BACKGROUND_LIMIT_SECONDS, static::BACKGROUND_LIMIT_SECONDS, 60);
    }

    /** Whether a copy of `$plannedEntryCount` files goes to a background job ({@see getBackgroundAboveItems()}) */
    public function isLargeEnoughForBackground(int $plannedEntryCount): bool
    {
        $backgroundAboveItems = $this->getBackgroundAboveItems();
        return $backgroundAboveItems > 0 && $plannedEntryCount > $backgroundAboveItems;
    }

    /**
     * The empty folders of a plan into a target that is no gated store, made by the store ({@see AgentDriveFolderTarget})
     * or named as left out: the part of {@see executeTransfer()} after the files, for a copy that copies its files in
     * slices ({@see AgentFileTransferSlicesService}).
     */
    public function makeEmptyFoldersOfPlan(AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance, AgentFileTransferPlan $agentFileTransferPlan): AgentDriveSaveResult
    {
        $agentDriveSaveResult = new AgentDriveSaveResult();
        $agentDriveSaveResult->savedFiles = new AgentDriveFiles();
        if ($agentFileTransferPlan->emptyFolderPaths === [] || $agentFileTransferPlan->targetPath === null) {
            return $agentDriveSaveResult;
        }
        $this->makeEmptyFolders($agentDriveStoresService->requireDriveStoreOfPath($agentFileTransferPlan->targetPath), $callProvenance, $agentFileTransferPlan, $agentDriveSaveResult);
        return $agentDriveSaveResult;
    }

    /**
     * The plan: every source as a part, a folder as its files below it.
     *
     * @param string[] $sourceArguments
     * @throws BadRequestException a target that is a reference or no folder path, too many files
     * @throws ForbiddenException a read-only target
     */
    public function planTransfer(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentDriveMounts $agentDriveMounts,
        array $sourceArguments,
        string $targetArgument
    ): AgentFileTransferPlan {
        $targetPath = $agentDriveStoresService->resolveDrivePath($agentDriveMounts, $targetArgument, $callProvenance);
        $targetMount = $targetPath->agentDriveMount;
        if ($targetMount === null || $targetPath->reference !== null) {
            throw new BadRequestException('`to` must be a folder path, not a file reference.');
        }
        $targetStore = $agentDriveStoresService->requireDriveStoreOfPath($targetPath);
        $isGatedTarget = $targetStore instanceof AgentDriveTransferTarget && $targetStore->handlesTransferInto($targetMount);
        if (!$isGatedTarget && $targetMount->getEffectiveWriteMode() === \DDD\Domain\AI\Entities\Drives\AgentDriveMount::MODE_READ_ONLY) {
            throw new ForbiddenException(sprintf('%s is read-only for you: nothing was copied.', $targetMount->isOwnDrive ? 'The own drive' : rtrim($targetMount->getPathPrefix(), '/')));
        }
        $agentFileTransferPlan = new AgentFileTransferPlan();
        $agentFileTransferPlan->targetPath = $targetPath;
        $agentFileTransferPlan->isGatedTarget = $isGatedTarget;
        foreach ($sourceArguments as $sourceArgument) {
            $sourcePath = $agentDriveStoresService->resolveDrivePath($agentDriveMounts, $sourceArgument, $callProvenance);
            $sourceFile = $this->findSourceFile($agentDriveStoresService, $callProvenance, $sourcePath);
            if ($sourceFile !== null && $sourceFile->isFolder) {
                $agentFileTransferPlan->expandedFolderCount++;
                $this->expandFolder($agentDriveStoresService, $callProvenance, $agentDriveMounts, $sourcePath, $sourceFile, static::joinFolder($targetPath->pathInMount, $sourceFile->name), $agentFileTransferPlan, 0);
            } else {
                $this->addPart($agentFileTransferPlan, $sourcePath, $targetPath->pathInMount);
            }
        }
        $plannedEntryCount = $agentFileTransferPlan->countPlannedEntries();
        if ($plannedEntryCount > $this->getMaximumInlineParts()) {
            throw new BadRequestException(sprintf(
                'These are %d files and empty folders; one copy takes at most %d. Copy fewer items or a smaller folder per call.',
                $plannedEntryCount,
                $this->getMaximumInlineParts()
            ));
        }
        return $agentFileTransferPlan;
    }

    /** Runs a plan: one store call per target folder, the results merged in the order of the plan */
    public function executeTransfer(AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance, AgentFileTransferPlan $agentFileTransferPlan): AgentDriveSaveResult
    {
        $targetPath = $agentFileTransferPlan->targetPath;
        $agentDriveStore = $agentDriveStoresService->requireDriveStoreOfPath($targetPath);
        if ($agentFileTransferPlan->isGatedTarget && $agentDriveStore instanceof AgentDriveTransferTarget) {
            // one step for the whole plan behind the store's gate (one approval)
            $gatedResult = $agentDriveStore->transferIntoMount($callProvenance, $agentFileTransferPlan);
            $gatedResult->refusedLines = [...$agentFileTransferPlan->refusedLines, ...$gatedResult->refusedLines];
            return $gatedResult;
        }
        $agentDriveSaveResult = new AgentDriveSaveResult();
        $agentDriveSaveResult->savedFiles = new AgentDriveFiles();
        $agentDriveSaveResult->refusedLines = $agentFileTransferPlan->refusedLines;
        foreach ($agentFileTransferPlan->groupSourcePathsByTargetFolder()->getElements() as $agentFileTransferFolder) {
            $folderResult = $agentDriveStore->saveDriveFiles($callProvenance, $agentFileTransferFolder->sourcePaths->getElements(), $targetPath->agentDriveMount, $agentFileTransferFolder->targetFolderPath);
            foreach (($folderResult->savedFiles ?? new AgentDriveFiles())->getElements() as $savedFile) {
                $agentDriveSaveResult->savedFiles->add($savedFile);
            }
            $agentDriveSaveResult->refusedLines = [...$agentDriveSaveResult->refusedLines, ...$folderResult->refusedLines];
        }
        $this->makeEmptyFolders($agentDriveStore, $callProvenance, $agentFileTransferPlan, $agentDriveSaveResult);
        return $agentDriveSaveResult;
    }

    /**
     * The empty folders of the plan in a target that is no gated store: made by a store that makes folders
     * ({@see AgentDriveFolderTarget}), else named as left out
     */
    protected function makeEmptyFolders(AgentDriveStore $agentDriveStore, AgentToolCallProvenance $callProvenance, AgentFileTransferPlan $agentFileTransferPlan, AgentDriveSaveResult $agentDriveSaveResult): void
    {
        $targetMount = $agentFileTransferPlan->targetPath->agentDriveMount;
        foreach ($agentFileTransferPlan->emptyFolderPaths as $emptyFolderPath) {
            if (!$agentDriveStore instanceof AgentDriveFolderTarget) {
                $agentDriveSaveResult->refusedLines[] = $emptyFolderPath . '/: an empty folder; this drive makes folders only with a file in them';
                continue;
            }
            try {
                $agentDriveSaveResult->createdFolderPaths[] = $agentDriveStore->ensureDriveFolder($callProvenance, $targetMount, $emptyFolderPath);
            } catch (NotFoundException|BadRequestException|ForbiddenException $folderRefusal) {
                $agentDriveSaveResult->refusedLines[] = $emptyFolderPath . '/: ' . $folderRefusal->getMessage();
            }
        }
    }

    /** The summary line of a run: counts of copied and refused files, of expanded folders and of empty folders made */
    public static function buildSummaryLine(AgentFileTransferPlan $agentFileTransferPlan, AgentDriveSaveResult $agentDriveSaveResult): string
    {
        $copiedCount = $agentDriveSaveResult->savedFiles?->count() ?? 0;
        $folderCount = count($agentDriveSaveResult->createdFolderPaths);
        if ($copiedCount === 0 && $folderCount === 0) {
            return 'Nothing was copied.';
        }
        return sprintf(
            'Copied %d file(s) into %s%s%s%s.',
            $copiedCount,
            $agentFileTransferPlan->targetPath->getWorkspacePath(),
            $agentFileTransferPlan->expandedFolderCount > 0 ? sprintf(', %d folder(s) with their structure', $agentFileTransferPlan->expandedFolderCount) : '',
            $folderCount > 0 ? sprintf(', %d empty folder(s) made', $folderCount) : '',
            $agentDriveSaveResult->refusedLines !== [] ? sprintf('; %d refused (below)', count($agentDriveSaveResult->refusedLines)) : ''
        );
    }

    public static function joinFolder(string $folderPath, string $name): string
    {
        $folderPath = trim($folderPath, '/');
        $name = trim($name, '/');
        return $folderPath === '' ? $name : ($name === '' ? $folderPath : $folderPath . '/' . $name);
    }

    /** The facts of a source when its store finds it (a file source answers nothing here: it is a file) */
    protected function findSourceFile(AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance, AgentDrivePath $sourcePath): ?AgentDriveFile
    {
        if ($sourcePath->agentDriveMount === null) {
            return null;
        }
        try {
            $foundFiles = $agentDriveStoresService->requireDriveStoreOfPath($sourcePath)->findDriveFiles($callProvenance, [$sourcePath]);
        } catch (NotFoundException|BadRequestException) {
            return null;
        }
        $firstFile = $foundFiles->first();
        return $firstFile instanceof AgentDriveFile ? $firstFile : null;
    }

    /** Every file below a folder as a part; subfolders become subfolders of the target, an empty folder a planned folder */
    protected function expandFolder(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentDriveMounts $agentDriveMounts,
        AgentDrivePath $folderPath,
        AgentDriveFile $folderFile,
        string $targetFolderPath,
        AgentFileTransferPlan $agentFileTransferPlan,
        int $depth
    ): void {
        $maximumFolderDepth = $this->getMaximumFolderDepth();
        if ($depth >= $maximumFolderDepth) {
            $agentFileTransferPlan->refusedLines[] = $folderFile->path . ': nested deeper than ' . $maximumFolderDepth . ' folders; copy its subfolders one by one';
            return;
        }
        $agentDriveStore = $agentDriveStoresService->requireDriveStoreOfPath($folderPath);
        $cursor = null;
        $hasEntries = false;
        do {
            $agentDriveListing = $agentDriveStore->listDriveFiles($callProvenance, $folderPath, $cursor, static::LISTING_PAGE_SIZE);
            foreach (($agentDriveListing->agentDriveFiles ?? new AgentDriveFiles())->getElements() as $childFile) {
                $hasEntries = true;
                $childPath = $agentDriveStoresService->resolveDrivePath($agentDriveMounts, $childFile->path !== '' ? $childFile->path : $childFile->reference, $callProvenance);
                if ($childFile->isFolder) {
                    $this->expandFolder($agentDriveStoresService, $callProvenance, $agentDriveMounts, $childPath, $childFile, static::joinFolder($targetFolderPath, $childFile->name), $agentFileTransferPlan, $depth + 1);
                    continue;
                }
                $this->addPart($agentFileTransferPlan, $childPath, $targetFolderPath);
                if ($agentFileTransferPlan->parts->count() > static::MAXIMUM_INLINE_PARTS) {
                    // the cap is passed: the plan is refused as a whole, no need to list further
                    return;
                }
            }
            $cursor = $agentDriveListing->nextCursor;
        } while ($cursor !== null);
        if (!$hasEntries) {
            // no file part makes it: the folder itself is planned
            $agentFileTransferPlan->emptyFolderPaths[] = trim($targetFolderPath, '/');
        }
    }

    protected function addPart(AgentFileTransferPlan $agentFileTransferPlan, AgentDrivePath $sourcePath, string $targetFolderPath): void
    {
        $agentFileTransferPart = new AgentFileTransferPart();
        $agentFileTransferPart->sourcePath = $sourcePath;
        $agentFileTransferPart->targetFolderPath = trim($targetFolderPath, '/');
        $agentFileTransferPlan->parts->add($agentFileTransferPart);
    }
}
