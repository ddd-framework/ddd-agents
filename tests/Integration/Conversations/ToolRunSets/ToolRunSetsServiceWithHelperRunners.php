<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use Symfony\Component\Process\Process;

/**
 * The set run with helper runners: the processes it starts run `bin/helper-runner.php` (the work of
 * `app:agent:run-tool-run-set` on the same doubles) instead of the console command, with the sink's and the
 * provider's durations of this run and a shared turn log
 */
class ToolRunSetsServiceWithHelperRunners extends ToolRunSetsServiceWithDoubles
{
    public int $maxRunnersOfSet = 4;

    public string $turnLogFilePath;

    public int $startedHelperRunnerCount = 0;

    public function getMaxRunnersOfSet(): int
    {
        return $this->maxRunnersOfSet;
    }

    public function canStartHelperRunners(): bool
    {
        return true;
    }

    /**
     * The command line of the console command (`… --no-debug app:agent:run-tool-run-set <set> --max-held-items=…
     * --result-file=…`) turned into the test script's, with this run's durations
     *
     * @param string[] $arguments
     */
    protected function createHelperRunnerProcess(array $arguments, string $projectDirectory): Process
    {
        $this->startedHelperRunnerCount++;
        $commandNamePosition = array_search(static::HELPER_RUNNER_COMMAND_NAME, $arguments, true);
        $commandArguments = array_slice($arguments, (int)$commandNamePosition + 1);
        return new Process(array_merge(
            [PHP_BINARY, __DIR__ . '/bin/helper-runner.php'],
            $commandArguments,
            [
                '--sink-write-seconds=' . $this->setRunAgentImageGenerationService->countingAgentFileSinksService->writeSeconds,
                '--provider-call-seconds=' . $this->setRunAgentImageGenerationService->fakeProviderImageGenerationService->fakeAdapter->callSeconds,
                '--turn-log=' . $this->turnLogFilePath,
            ],
            $this->recordingSetRunAgentService->admitsNextQueuedItemAfterEachEnd ? ['--admits-next-queued=1'] : []
        ));
    }
}
