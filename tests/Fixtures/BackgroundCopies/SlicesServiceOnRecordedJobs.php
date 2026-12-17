<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundCopies;

use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Domain\AI\Services\Drives\AgentFileTransferSlicesService;
use Symfony\Component\Process\Process;

/**
 * The slices of a background copy in the tests: the job and its stop from the recording service; with
 * {@see $runsSliceProcesses} the slices run side by side as real PHP processes that wait a moment and print the result
 * line of the files they were given (no console, no store), each start counted.
 */
class SlicesServiceOnRecordedJobs extends AgentFileTransferSlicesService
{
    /** @var bool Whether slices run side by side in processes (else one after the other in this process) */
    public bool $runsSliceProcesses = false;

    /** @var int How long a slice process works, in milliseconds */
    public int $sliceProcessMilliseconds = 300;

    /** @var int Slice processes started */
    public int $startedSliceProcessCount = 0;

    /** @var int After this many looks at the stop the job counts as stopped; null = never */
    public ?int $stoppedAfterLooks = null;

    protected int $stopLookCount = 0;

    public function __construct(public RecordingContinuationBackgroundJobsService $recordingContinuationBackgroundJobsService)
    {
    }

    protected function getToolCallBackgroundJobsService(): AgentToolCallBackgroundJobsService
    {
        return $this->recordingContinuationBackgroundJobsService;
    }

    protected function findJobIdOfRunningBody(): ?int
    {
        return $this->runsSliceProcesses ? 41 : null;
    }

    protected function canStartSliceProcesses(): bool
    {
        return $this->runsSliceProcesses;
    }

    protected function findSliceConsoleScriptPath(): ?string
    {
        return 'bin/console';
    }

    protected function isJobOfRunningBodyStopped(): bool
    {
        $this->stopLookCount++;
        return ($this->stoppedAfterLooks !== null && $this->stopLookCount > $this->stoppedAfterLooks) || parent::isJobOfRunningBodyStopped();
    }

    /** A PHP process that reads the slice from its input and prints the result line of its sources after a pause */
    protected function createSliceProcess(array $arguments, ?string $workingDirectory): Process
    {
        $this->startedSliceProcessCount++;
        $sliceScript = 'usleep(' . ($this->sliceProcessMilliseconds * 1000) . ');'
            . '$slice = json_decode(stream_get_contents(STDIN));'
            . '$files = [];'
            . 'foreach ($slice->sources as $source) { $files[] = ["storeName" => "testdrive", "reference" => "drive/9" . count($files), "path" => rtrim($slice->target, "/") . "/" . basename($source), "name" => basename($source)]; }'
            . 'echo "noise before the result\n";'
            . 'echo "' . self::SLICE_RESULT_LINE_PREFIX . '" . json_encode(["savedFiles" => $files, "refusedLines" => [], "createdFolderPaths" => []]) . "\n";';
        return new Process([PHP_BINARY, '-r', $sliceScript]);
    }
}
