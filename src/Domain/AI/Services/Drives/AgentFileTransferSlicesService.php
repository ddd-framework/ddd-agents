<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCallWriteGuard;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Drives\AgentDrivePath;
use DDD\Domain\AI\Entities\Drives\AgentDrivePaths;
use DDD\Domain\AI\Entities\Drives\AgentDriveSaveResult;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferPlan;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferProgress;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferSlice;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferSlices;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolExecutionTimeoutException;
use DDD\Domain\AI\Entities\UsageLogs\Enums\AIUsageInitiator;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\AI\Services\AIUsageEnvelopesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallScopeService;
use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Infrastructure\Services\Service;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Runs the copying of a background `copyFiles` job in slices: a few files of one target folder per store call
 * ({@see AgentDriveStore::saveDriveFiles()}), several slices side by side, each in a console process of its own
 * (`app:agent:copy-files-slice`, {@see runSliceOfJob()}), at most `AI.drives.copyFiles.parallelTransfers` at once
 * ({@see getParallelTransfers()}, default 4, 1 … 8). The store's per-file flow is unchanged: each process makes the
 * same store call the turn made, only for fewer files, so a store that writes a file and releases it later (a scan
 * that decides afterwards) works as before.
 *
 * After every slice the progress of the job is recorded ({@see AgentFileTransferProgress::buildProgressNote()}, the
 * live note of the job: the owner's chat line, the agent's `check_delegations`), and a stop of the job (the owner, the
 * agent, the turn's stop) is read: no further slice starts, the running processes are stopped, the slices left out are
 * named. The job's time limit throws into the wait loop; the running processes are stopped on the way out, so no copy
 * outlives its job.
 *
 * Side by side only inside the worker of a background job with a console script for child processes
 * ({@see AgentToolCallForkJoinService::canStartChildProcesses()}); everywhere else the slices run one after the other in
 * this process. Before slices run side by side the target folders are made once ({@see AgentDriveFolderTarget}), so two
 * processes never race to create the same folder.
 */
class AgentFileTransferSlicesService extends Service
{
    /** @var int Slices at once when `AI.drives.copyFiles.parallelTransfers` is not set */
    public const int DEFAULT_PARALLEL_TRANSFERS = 4;

    /** @var int The most slices at once, whatever the setting says (the drive service's and the provider's request budget) */
    public const int MAX_PARALLEL_TRANSFERS = 8;

    /** @var int The most files one slice copies (small slices: an even load and a progress line that moves) */
    public const int MAX_FILES_PER_SLICE = 3;

    /** @var string The console command one slice process runs */
    public const string SLICE_COMMAND_NAME = 'app:agent:copy-files-slice';

    /** @var string The prefix of the one output line that carries a slice's result (everything else on stdout is ignored) */
    public const string SLICE_RESULT_LINE_PREFIX = 'DDD_COPY_FILES_SLICE_RESULT:';

    /** @var int Pause between two looks at the running slice processes */
    public const int SLICE_POLL_MILLISECONDS = 200;

    /** @var int The most seconds one slice process runs (the job's own limit ends the whole copy earlier) */
    public const int SLICE_TIMEOUT_SECONDS = 600;

    /** @var string The failure of a slice whose process ended without a result */
    public const string SLICE_WITHOUT_RESULT_REASON = 'the copy process of these files ended without a result (exit %s)';

    /** @var string The failure of a slice the stop of the job ended or left out */
    public const string SLICE_STOPPED_REASON = 'not copied: the background job was stopped';

    /** @var int The most slices that ran at once in the last {@see runSlices()} of this instance (a measured fact) */
    protected int $mostSlicesRunAtOnce = 0;

    /** Slices one background copy runs at once: `AI.drives.copyFiles.parallelTransfers` (1 … {@see MAX_PARALLEL_TRANSFERS}) */
    public function getParallelTransfers(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::COPY_FILES_PARALLEL_TRANSFERS, static::DEFAULT_PARALLEL_TRANSFERS, 1, static::MAX_PARALLEL_TRANSFERS);
    }

    /** The most slices that ran at once in the last {@see runSlices()} */
    public function getMostSlicesRunAtOnce(): int
    {
        return $this->mostSlicesRunAtOnce;
    }

    /**
     * The slices of one planned target: per target folder, its sources in slices of at most {@see MAX_FILES_PER_SLICE}
     * files (smaller when there are few, so every slot gets work). Sources of the same name stay in one slice: the second
     * copy must see the first as the target's newest version, as one after the other did.
     */
    public function buildSlicesOfPlan(int $targetIndex, AgentFileTransferPlan $agentFileTransferPlan, int $parallelTransfers): AgentFileTransferSlices
    {
        $agentFileTransferSlices = new AgentFileTransferSlices();
        $targetPath = $agentFileTransferPlan->targetPath;
        if ($targetPath === null) {
            return $agentFileTransferSlices;
        }
        foreach ($agentFileTransferPlan->groupSourcePathsByTargetFolder()->getElements() as $agentFileTransferFolder) {
            $sourcePathsByName = [];
            foreach ($agentFileTransferFolder->sourcePaths->getElements() as $sourcePath) {
                $sourcePathsByName[mb_strtolower($this->findNameOfSource($sourcePath))][] = $sourcePath;
            }
            $sourceCount = $agentFileTransferFolder->sourcePaths->count();
            $filesPerSlice = max(1, min(static::MAX_FILES_PER_SLICE, (int)ceil($sourceCount / max(1, $parallelTransfers * 2))));
            $currentSlice = null;
            foreach ($sourcePathsByName as $sourcePathsOfName) {
                if ($currentSlice === null || $currentSlice->countSourceFiles() + count($sourcePathsOfName) > $filesPerSlice) {
                    $currentSlice = $this->buildEmptySlice($targetIndex, $targetPath, $agentFileTransferFolder->targetFolderPath);
                    $agentFileTransferSlices->add($currentSlice);
                }
                foreach ($sourcePathsOfName as $sourcePath) {
                    $currentSlice->sourcePaths->add($sourcePath);
                    $currentSlice->sourceArguments[] = $sourcePath->argument !== '' ? $sourcePath->argument : $sourcePath->getWorkspacePath();
                }
            }
        }
        return $agentFileTransferSlices;
    }

    /**
     * Runs every slice and counts it into `$agentFileTransferProgress`: side by side in slice processes inside the
     * worker of a background job (more than one slice, more than one at once, a console script), else one after the
     * other here.
     *
     * @throws AgentRunClaimLostException
     * @throws AgentToolExecutionTimeoutException the job's limit: the running processes are stopped first
     */
    public function runSlices(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentFileTransferSlices $agentFileTransferSlices,
        AgentFileTransferProgress $agentFileTransferProgress
    ): void {
        $this->mostSlicesRunAtOnce = 0;
        $parallelTransfers = $this->getParallelTransfers();
        $agentBackgroundJobId = $this->findJobIdOfRunningBody();
        if ($agentFileTransferSlices->count() > 1 && $parallelTransfers > 1 && $agentBackgroundJobId !== null && $this->canStartSliceProcesses()) {
            $this->makeTargetFoldersOfSlices($agentDriveStoresService, $callProvenance, $agentFileTransferSlices);
            $this->runSlicesSideBySide($agentBackgroundJobId, $agentFileTransferSlices, $agentFileTransferProgress, $parallelTransfers);
            return;
        }
        $this->runSlicesOneAfterAnother($agentDriveStoresService, $callProvenance, $agentFileTransferSlices, $agentFileTransferProgress);
    }

    /**
     * One slice in this process: the store call with the slice's sources. A refusal of the whole call (a read-only
     * target, a missing folder) and an internal error fail the slice (an internal error is reported); the call's time
     * limit and a lost claim end the whole copy.
     *
     * @throws AgentRunClaimLostException
     * @throws AgentToolExecutionTimeoutException
     */
    public function runSliceInThisProcess(AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance, AgentFileTransferSlice $agentFileTransferSlice): void
    {
        $targetPath = $agentFileTransferSlice->targetPath;
        if ($targetPath === null || $targetPath->agentDriveMount === null || $agentFileTransferSlice->sourcePaths === null) {
            $agentFileTransferSlice->failureReason = 'the target of these files is not known here';
            return;
        }
        try {
            $agentFileTransferSlice->saveResult = $agentDriveStoresService->requireDriveStoreOfPath($targetPath)->saveDriveFiles(
                $callProvenance,
                $agentFileTransferSlice->sourcePaths->getElements(),
                $targetPath->agentDriveMount,
                $agentFileTransferSlice->targetFolderPath
            );
        } catch (AgentRunClaimLostException|AgentToolExecutionTimeoutException $mustEndTheCopy) {
            throw $mustEndTheCopy;
        } catch (BadRequestException|ForbiddenException|NotFoundException $sliceRefusal) {
            $agentFileTransferSlice->failureReason = $sliceRefusal->getMessage();
        } catch (Throwable $sliceFailure) {
            $this->logSliceFailure($sliceFailure, $agentFileTransferSlice);
            $agentFileTransferSlice->failureReason = 'copying these files failed with an internal error; it was reported';
        }
    }

    /**
     * The work of ONE slice process (`app:agent:copy-files-slice`): the provenance of the job's call (its conversation's
     * account, the call's mounts), the call's scope for ports without call context, the conversation write guard of a
     * background body; the target and every source resolved again from their arguments (a source that no longer
     * resolves is a refused line); then the one store call. A job that ended or was stopped copies nothing.
     *
     * @param string[] $sourceArguments
     * @throws RuntimeException the job does not run (ended, stopped, its data gone)
     * @throws Throwable a failure of the store call (the parent fails the slice)
     */
    public function runSliceOfJob(int $agentBackgroundJobId, string $targetArgument, string $targetFolderPath, array $sourceArguments): AgentDriveSaveResult
    {
        $callProvenance = $this->getToolCallBackgroundJobsService()->buildProvenanceOfJobCall($agentBackgroundJobId);
        if ($callProvenance === null) {
            throw new RuntimeException('The background job ' . $agentBackgroundJobId . ' does not run any more: these files were not copied.');
        }
        $agentToolCallScopeService = $this->getAgentToolCallScopeService();
        $outerToolCallProvenance = $agentToolCallScopeService->enterToolCall($callProvenance);
        // the model calls a store makes on the way (none for a plain copy) book under the call's account, as in the worker
        $aIUsageEnvelopesService = $this->getAIUsageEnvelopesService();
        $usageEnvelopeContext = $aIUsageEnvelopesService->openEnvelope(
            $callProvenance->conversation?->accountId ?? null,
            AgentAIUsageScope::ENVELOPE_MCP_TOOL_CALL,
            AIUsageInitiator::ACCOUNT
        );
        AgentBackgroundToolCallWriteGuard::open((string)($callProvenance->toolName ?? 'copyFiles'));
        try {
            $agentDriveStoresService = $this->getAgentDriveStoresService();
            $agentDriveMounts = $agentDriveStoresService->findMountsOfCall($callProvenance);
            $targetPath = $agentDriveStoresService->resolveDrivePath($agentDriveMounts, $targetArgument, $callProvenance);
            $agentDriveSaveResult = new AgentDriveSaveResult();
            $sourcePaths = new AgentDrivePaths();
            foreach ($sourceArguments as $sourceArgument) {
                try {
                    $sourcePath = $agentDriveStoresService->resolveDrivePath($agentDriveMounts, (string)$sourceArgument, $callProvenance);
                    $sourcePaths->add($sourcePath);
                } catch (BadRequestException|ForbiddenException|NotFoundException $sourceRefusal) {
                    $agentDriveSaveResult->refusedLines[] = $sourceArgument . ': ' . $sourceRefusal->getMessage();
                }
            }
            $agentFileTransferSlice = $this->buildEmptySlice(0, $targetPath, $targetFolderPath);
            $agentFileTransferSlice->sourcePaths = $sourcePaths;
            if ($sourcePaths->count() > 0) {
                $this->runSliceInThisProcess($agentDriveStoresService, $callProvenance, $agentFileTransferSlice);
                if ($agentFileTransferSlice->failureReason !== null) {
                    throw new RuntimeException($agentFileTransferSlice->failureReason);
                }
            }
            $storeResult = $agentFileTransferSlice->saveResult ?? new AgentDriveSaveResult();
            $storeResult->refusedLines = [...$agentDriveSaveResult->refusedLines, ...$storeResult->refusedLines];
            return $storeResult;
        } finally {
            AgentBackgroundToolCallWriteGuard::close();
            $aIUsageEnvelopesService->closeEnvelope($usageEnvelopeContext);
            $agentToolCallScopeService->leaveToolCall($outerToolCallProvenance);
        }
    }

    /** The one output line of a slice process that carries its result */
    public static function encodeSliceResultLine(AgentDriveSaveResult $agentDriveSaveResult): string
    {
        return static::SLICE_RESULT_LINE_PREFIX . json_encode($agentDriveSaveResult->toObject(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** The result of a slice process from its output (the last line with {@see SLICE_RESULT_LINE_PREFIX}); null without one */
    public static function decodeSliceResultOfOutput(string $processOutput): ?AgentDriveSaveResult
    {
        $resultJson = null;
        foreach (preg_split('/\R/', $processOutput) ?: [] as $outputLine) {
            if (str_starts_with($outputLine, static::SLICE_RESULT_LINE_PREFIX)) {
                $resultJson = substr($outputLine, strlen(static::SLICE_RESULT_LINE_PREFIX));
            }
        }
        if ($resultJson === null) {
            return null;
        }
        $decodedResult = json_decode($resultJson, false);
        if (!is_object($decodedResult)) {
            return null;
        }
        $agentDriveSaveResult = new AgentDriveSaveResult();
        $agentDriveSaveResult->setPropertiesFromObject($decodedResult);
        return $agentDriveSaveResult;
    }

    /**
     * The slices one after the other in this process; a stop of the job leaves the rest out.
     *
     * @throws AgentRunClaimLostException
     * @throws AgentToolExecutionTimeoutException
     */
    protected function runSlicesOneAfterAnother(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentFileTransferSlices $agentFileTransferSlices,
        AgentFileTransferProgress $agentFileTransferProgress
    ): void {
        foreach ($agentFileTransferSlices->getElements() as $agentFileTransferSlice) {
            if ($this->isJobOfRunningBodyStopped()) {
                $this->markSlicesLeftOutByStop($agentFileTransferSlices, $agentFileTransferProgress);
                $this->recordProgress($agentFileTransferProgress);
                return;
            }
            $this->mostSlicesRunAtOnce = max($this->mostSlicesRunAtOnce, 1);
            $this->runSliceInThisProcess($agentDriveStoresService, $callProvenance, $agentFileTransferSlice);
            $agentFileTransferProgress->addSliceOutcome($agentFileTransferSlice);
            $this->recordProgress($agentFileTransferProgress);
        }
    }

    /**
     * The slices side by side, at most `$parallelTransfers` processes at once: a slice starts when a process ended. A
     * stop of the job stops the running processes and leaves the rest out; a throw (the job's limit) stops them too.
     *
     * @throws AgentToolExecutionTimeoutException
     */
    protected function runSlicesSideBySide(int $agentBackgroundJobId, AgentFileTransferSlices $agentFileTransferSlices, AgentFileTransferProgress $agentFileTransferProgress, int $parallelTransfers): void
    {
        $waitingSlices = $agentFileTransferSlices->getElements();
        /** @var array<int, Process> $processesBySliceKey method-local: the running process of each slice */
        $processesBySliceKey = [];
        /** @var array<int, AgentFileTransferSlice> $runningSlicesBySliceKey method-local */
        $runningSlicesBySliceKey = [];
        try {
            while ($waitingSlices !== [] || $processesBySliceKey !== []) {
                if ($this->isJobOfRunningBodyStopped()) {
                    $this->stopSliceProcesses($processesBySliceKey);
                    foreach ($runningSlicesBySliceKey as $runningSlice) {
                        $runningSlice->wasSkippedByStop = true;
                        $runningSlice->failureReason = static::SLICE_STOPPED_REASON . ' while these files were copied; some may have arrived';
                    }
                    $processesBySliceKey = [];
                    $runningSlicesBySliceKey = [];
                    $this->markSlicesLeftOutByStop($agentFileTransferSlices, $agentFileTransferProgress);
                    $this->recordProgress($agentFileTransferProgress);
                    return;
                }
                while ($waitingSlices !== [] && count($processesBySliceKey) < $parallelTransfers) {
                    $nextSlice = array_shift($waitingSlices);
                    $sliceKey = spl_object_id($nextSlice);
                    try {
                        $processesBySliceKey[$sliceKey] = $this->startSliceProcess($agentBackgroundJobId, $nextSlice);
                        $runningSlicesBySliceKey[$sliceKey] = $nextSlice;
                    } catch (Throwable $startFailure) {
                        $this->logSliceFailure($startFailure, $nextSlice);
                        $nextSlice->failureReason = 'the copy process of these files could not start';
                        $agentFileTransferProgress->addSliceOutcome($nextSlice);
                    }
                }
                $this->mostSlicesRunAtOnce = max($this->mostSlicesRunAtOnce, count($processesBySliceKey));
                $hasEndedSlice = false;
                foreach ($processesBySliceKey as $sliceKey => $sliceProcess) {
                    if ($sliceProcess->isRunning()) {
                        continue;
                    }
                    $endedSlice = $runningSlicesBySliceKey[$sliceKey];
                    $this->collectSliceOutcome($endedSlice, $sliceProcess);
                    $agentFileTransferProgress->addSliceOutcome($endedSlice);
                    unset($processesBySliceKey[$sliceKey], $runningSlicesBySliceKey[$sliceKey]);
                    $hasEndedSlice = true;
                }
                if ($hasEndedSlice) {
                    $this->recordProgress($agentFileTransferProgress);
                    continue;
                }
                $this->pauseMilliseconds(static::SLICE_POLL_MILLISECONDS);
            }
        } finally {
            // the job's limit (a throw into this loop) or any other way out: no slice process outlives the copy
            $this->stopSliceProcesses($processesBySliceKey);
        }
    }

    /**
     * The result of an ended slice process: its result line, else a failure with its exit code (stderr logged).
     */
    protected function collectSliceOutcome(AgentFileTransferSlice $agentFileTransferSlice, Process $sliceProcess): void
    {
        $agentDriveSaveResult = null;
        try {
            $agentDriveSaveResult = static::decodeSliceResultOfOutput($sliceProcess->getOutput());
        } catch (Throwable $decodeFailure) {
            $this->logSliceFailure($decodeFailure, $agentFileTransferSlice);
        }
        if ($agentDriveSaveResult !== null && $sliceProcess->getExitCode() === 0) {
            $agentFileTransferSlice->saveResult = $agentDriveSaveResult;
            return;
        }
        $failureLine = $this->findLastErrorLineOfSliceProcess($sliceProcess);
        $agentFileTransferSlice->failureReason = $failureLine ?? sprintf(static::SLICE_WITHOUT_RESULT_REASON, (string)($sliceProcess->getExitCode() ?? '?'));
        DDDService::instance()->getLogger()->warning('[copyFiles] a slice process ended without a result', [
            'exitCode' => $sliceProcess->getExitCode(),
            'sources' => $agentFileTransferSlice->sourceArguments,
            'errorOutput' => mb_substr($sliceProcess->getErrorOutput(), -1000),
        ]);
    }

    /** The failure a slice process printed for the parent (`failed: …`, written by the command); null when none */
    protected function findLastErrorLineOfSliceProcess(Process $sliceProcess): ?string
    {
        $failureLine = null;
        foreach (preg_split('/\R/', $sliceProcess->getOutput()) ?: [] as $outputLine) {
            if (str_starts_with($outputLine, 'failed: ')) {
                $failureLine = mb_substr(substr($outputLine, strlen('failed: ')), 0, 300);
            }
        }
        return $failureLine;
    }

    /**
     * Starts the process of one slice: the job's id as its argument, the slice (target, folder, sources) on its input.
     *
     * @throws RuntimeException no console script
     */
    protected function startSliceProcess(int $agentBackgroundJobId, AgentFileTransferSlice $agentFileTransferSlice): Process
    {
        $consoleScriptPath = $this->findSliceConsoleScriptPath();
        if ($consoleScriptPath === null) {
            throw new RuntimeException('No console script for the copy processes.');
        }
        $sliceProcess = $this->createSliceProcess(
            [PHP_BINARY, '-d', 'memory_limit=1024M', $consoleScriptPath, '--no-debug', static::SLICE_COMMAND_NAME, (string)$agentBackgroundJobId],
            $this->getAgentToolCallForkJoinService()->findProjectDirectory()
        );
        $sliceProcess->setInput(json_encode([
            'target' => $agentFileTransferSlice->targetArgument,
            'targetFolderPath' => $agentFileTransferSlice->targetFolderPath,
            'sources' => array_values($agentFileTransferSlice->sourceArguments),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $sliceProcess->setTimeout((float)static::SLICE_TIMEOUT_SECONDS);
        $sliceProcess->start();
        return $sliceProcess;
    }

    /** The console script the slice processes run: the one of the fork-join's child processes; null without one */
    protected function findSliceConsoleScriptPath(): ?string
    {
        return $this->getAgentToolCallForkJoinService()->findChildProcessConsoleScriptPath();
    }

    /**
     * The process of one slice (a test replaces it)
     *
     * @param string[] $arguments
     */
    protected function createSliceProcess(array $arguments, ?string $workingDirectory): Process
    {
        return new Process($arguments, $workingDirectory);
    }

    /** Whether slice processes can start: the console script of the child processes exists */
    protected function canStartSliceProcesses(): bool
    {
        return $this->getAgentToolCallForkJoinService()->canStartChildProcesses();
    }

    /**
     * The target folders of the slices made once before they run side by side ({@see AgentDriveFolderTarget}): two
     * processes never create the same folder at the same moment. A refusal is left to the slices (each names it).
     *
     * @throws AgentRunClaimLostException
     * @throws AgentToolExecutionTimeoutException
     */
    protected function makeTargetFoldersOfSlices(AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance, AgentFileTransferSlices $agentFileTransferSlices): void
    {
        /** @var array<string, bool> $madeFolderKeys method-local */
        $madeFolderKeys = [];
        foreach ($agentFileTransferSlices->getElements() as $agentFileTransferSlice) {
            $targetPath = $agentFileTransferSlice->targetPath;
            if ($targetPath === null || $targetPath->agentDriveMount === null) {
                continue;
            }
            $folderKey = $targetPath->getWorkspacePath() . "\n" . $agentFileTransferSlice->targetFolderPath;
            if (isset($madeFolderKeys[$folderKey])) {
                continue;
            }
            $madeFolderKeys[$folderKey] = true;
            try {
                $agentDriveStore = $agentDriveStoresService->requireDriveStoreOfPath($targetPath);
                if ($agentDriveStore instanceof AgentDriveFolderTarget && trim($agentFileTransferSlice->targetFolderPath, '/') !== '') {
                    $agentDriveStore->ensureDriveFolder($callProvenance, $targetPath->agentDriveMount, $agentFileTransferSlice->targetFolderPath);
                }
            } catch (AgentRunClaimLostException|AgentToolExecutionTimeoutException $mustEndTheCopy) {
                throw $mustEndTheCopy;
            } catch (Throwable) {
                // the slices of the folder name the refusal themselves
            }
        }
    }

    /** Every slice that has not run is left out by the stop: its files count as not copied */
    protected function markSlicesLeftOutByStop(AgentFileTransferSlices $agentFileTransferSlices, AgentFileTransferProgress $agentFileTransferProgress): void
    {
        foreach ($agentFileTransferSlices->getElements() as $agentFileTransferSlice) {
            if ($agentFileTransferSlice->hasRun() && !$agentFileTransferSlice->wasSkippedByStop) {
                continue;
            }
            $agentFileTransferSlice->wasSkippedByStop = true;
            $agentFileTransferSlice->failureReason ??= static::SLICE_STOPPED_REASON;
            $agentFileTransferProgress->addSliceOutcome($agentFileTransferSlice);
        }
    }

    /**
     * @param array<int, Process> $processesBySliceKey
     */
    protected function stopSliceProcesses(array $processesBySliceKey): void
    {
        foreach ($processesBySliceKey as $sliceProcess) {
            try {
                if ($sliceProcess->isRunning()) {
                    $sliceProcess->stop(2);
                }
            } catch (Throwable) {
                // a process that is gone already
            }
        }
    }

    /** The progress as the job's live note (a no-op outside a job's body) */
    protected function recordProgress(AgentFileTransferProgress $agentFileTransferProgress): void
    {
        $this->getToolCallBackgroundJobsService()->recordProgressOfRunningBody($agentFileTransferProgress->buildProgressNote());
    }

    /** Whether the job of the running body was stopped (false outside a job's body) */
    protected function isJobOfRunningBodyStopped(): bool
    {
        return $this->getToolCallBackgroundJobsService()->isRunningBodyStopped();
    }

    /** The job whose body runs now in this worker; null outside one (slices then run one after the other) */
    protected function findJobIdOfRunningBody(): ?int
    {
        $agentBackgroundJob = $this->getToolCallBackgroundJobsService()->findJobOfRunningBody();
        return isset($agentBackgroundJob->id) ? (int)$agentBackgroundJob->id : null;
    }

    protected function buildEmptySlice(int $targetIndex, AgentDrivePath $targetPath, string $targetFolderPath): AgentFileTransferSlice
    {
        $agentFileTransferSlice = new AgentFileTransferSlice();
        $agentFileTransferSlice->targetIndex = $targetIndex;
        $agentFileTransferSlice->targetPath = $targetPath;
        $agentFileTransferSlice->targetArgument = $targetPath->getWorkspacePath();
        $agentFileTransferSlice->targetFolderPath = $targetFolderPath;
        $agentFileTransferSlice->sourcePaths = new AgentDrivePaths();
        return $agentFileTransferSlice;
    }

    /** The name a source lands under (its last path segment, else its argument) */
    protected function findNameOfSource(AgentDrivePath $sourcePath): string
    {
        $sourceName = basename(trim($sourcePath->pathInMount !== '' ? $sourcePath->pathInMount : $sourcePath->argument, '/'));
        return $sourceName !== '' ? $sourceName : $sourcePath->argument;
    }

    protected function logSliceFailure(Throwable $sliceFailure, AgentFileTransferSlice $agentFileTransferSlice): void
    {
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($sliceFailure, LogLevel::ERROR, ['tool' => 'copyFiles', 'target' => $agentFileTransferSlice->targetArgument, 'folder' => $agentFileTransferSlice->targetFolderPath]);
        } catch (Throwable) {
            DDDService::instance()->getLogger()->error('[copyFiles] a slice failed', ['target' => $agentFileTransferSlice->targetArgument, 'reason' => $sliceFailure::class . ': ' . mb_substr($sliceFailure->getMessage(), 0, 200)]);
        }
    }

    protected function pauseMilliseconds(int $milliseconds): void
    {
        usleep($milliseconds * 1000);
    }

    protected function getToolCallBackgroundJobsService(): AgentToolCallBackgroundJobsService
    {
        /** @var AgentToolCallBackgroundJobsService $agentToolCallBackgroundJobsService */
        $agentToolCallBackgroundJobsService = DDDService::instance()->getService(AgentToolCallBackgroundJobsService::class);
        return $agentToolCallBackgroundJobsService;
    }

    protected function getAgentToolCallForkJoinService(): AgentToolCallForkJoinService
    {
        /** @var AgentToolCallForkJoinService $agentToolCallForkJoinService */
        $agentToolCallForkJoinService = DDDService::instance()->getService(AgentToolCallForkJoinService::class);
        return $agentToolCallForkJoinService;
    }

    protected function getAgentDriveStoresService(): AgentDriveStoresService
    {
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
        return $agentDriveStoresService;
    }

    protected function getAIUsageEnvelopesService(): AIUsageEnvelopesService
    {
        /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
        $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
        return $aIUsageEnvelopesService;
    }

    protected function getAgentToolCallScopeService(): AgentToolCallScopeService
    {
        /** @var AgentToolCallScopeService $agentToolCallScopeService */
        $agentToolCallScopeService = DDDService::instance()->getService(AgentToolCallScopeService::class);
        return $agentToolCallScopeService;
    }
}
