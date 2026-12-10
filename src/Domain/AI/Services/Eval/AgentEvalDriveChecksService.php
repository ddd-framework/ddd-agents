<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Evals\AgentEvalDriveAfterRunCheck;
use DDD\Domain\AI\Entities\Evals\AgentEvalListedDriveFiles;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * Runs the drive check after an evaluation run ({@see AgentEvalDriveAfterRunCheck}, `expect.driveAfterRun`): lists
 * the folders its patterns name, recursively, through the drive stores ({@see AgentDriveStoresService}) under the
 * harness's provenance (the case's own workspace, so the own drive is the case's scratch drive), and checks the
 * patterns on the files found.
 *
 * Facts only: no byte is read. A folder that does not exist (or that the harness may not read) lists no file; a
 * store without drives makes every `present` pattern fail with its own sentence.
 */
class AgentEvalDriveChecksService extends Service
{
    /** @var int The entries of one listing page */
    public const int LISTING_PAGE_SIZE = 200;

    /** @var int The deepest folder the walk enters below a listed folder */
    public const int MAX_FOLDER_DEPTH = 12;

    /** @var string The sentence of a check that found no drive store */
    public const string NO_DRIVE_STORE_FAILURE = 'driveAfterRun: no drive store is installed, nothing can be listed';

    /**
     * The failures of the check in the drive the provenance reaches; empty when every pattern holds.
     *
     * @return string[]
     */
    public function evaluateDriveAfterRun(AgentEvalDriveAfterRunCheck $agentEvalDriveAfterRunCheck, AgentToolCallProvenance $harnessToolCallProvenance): array
    {
        if (!$agentEvalDriveAfterRunCheck->hasExpectations()) {
            return [];
        }
        $agentDriveStoresService = $this->getAgentDriveStoresService();
        if (!$agentDriveStoresService->hasDriveStores()) {
            return [static::NO_DRIVE_STORE_FAILURE];
        }
        $agentDriveMounts = $agentDriveStoresService->findMountsOfCall($harnessToolCallProvenance);
        $agentEvalListedDriveFiles = new AgentEvalListedDriveFiles();
        $isListingCut = false;
        foreach ($agentEvalDriveAfterRunCheck->buildListedFolders() as $listedFolder) {
            $isListingCut = $this->collectFilePathsBelow($agentDriveMounts, $harnessToolCallProvenance, $listedFolder, 0, $agentEvalListedDriveFiles) || $isListingCut;
            if ($isListingCut) {
                break;
            }
        }
        return $agentEvalDriveAfterRunCheck->evaluateListedFiles($agentEvalListedDriveFiles->filePaths, $isListingCut);
    }

    /**
     * Adds the paths of the files below a folder (every page, every subfolder down to {@see MAX_FOLDER_DEPTH}) to
     * `$agentEvalListedDriveFiles`. A folder that does not exist or may not be read adds nothing.
     *
     * @return bool whether the walk stopped at {@see AgentEvalDriveAfterRunCheck::MAX_LISTED_FILES}
     */
    public function collectFilePathsBelow(
        AgentDriveMounts $agentDriveMounts,
        AgentToolCallProvenance $harnessToolCallProvenance,
        string $folder,
        int $depth,
        AgentEvalListedDriveFiles $agentEvalListedDriveFiles
    ): bool {
        $agentDriveStoresService = $this->getAgentDriveStoresService();
        try {
            $agentDrivePath = $agentDriveStoresService->resolveDrivePath($agentDriveMounts, $folder === '' ? '/' : $folder, $harnessToolCallProvenance);
            $agentDriveStore = $agentDriveStoresService->requireDriveStoreOfPath($agentDrivePath);
        } catch (NotFoundException|BadRequestException) {
            return false;
        }
        $cursor = null;
        do {
            try {
                $agentDriveListing = $agentDriveStore->listDriveFiles($harnessToolCallProvenance, $agentDrivePath, $cursor, static::LISTING_PAGE_SIZE);
            } catch (NotFoundException|BadRequestException) {
                return false;
            }
            foreach ($agentDriveListing->agentDriveFiles?->getElements() ?? [] as $agentDriveFile) {
                $filePath = ltrim($agentDriveFile->path, '/');
                if ($agentDriveFile->isFolder) {
                    if ($depth < static::MAX_FOLDER_DEPTH && $filePath !== '' && $filePath !== ltrim($folder, '/')
                        && $this->collectFilePathsBelow($agentDriveMounts, $harnessToolCallProvenance, $filePath, $depth + 1, $agentEvalListedDriveFiles)) {
                        return true;
                    }
                    continue;
                }
                $agentEvalListedDriveFiles->addFilePath($filePath);
                if ($agentEvalListedDriveFiles->countFilePaths() >= AgentEvalDriveAfterRunCheck::MAX_LISTED_FILES) {
                    return true;
                }
            }
            $cursor = $agentDriveListing->nextCursor;
        } while ($cursor !== null && $cursor !== '');
        return false;
    }

    protected function getAgentDriveStoresService(): AgentDriveStoresService
    {
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
        return $agentDriveStoresService;
    }
}
