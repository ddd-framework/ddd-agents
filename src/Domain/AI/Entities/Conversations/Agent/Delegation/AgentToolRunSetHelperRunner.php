<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Delegation;

use Symfony\Component\Process\Process;

/**
 * One helper runner of a set run ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolRunSetsService}): a
 * console process of its own (`app:agent:run-tool-run-set`) that claims items of the same set, starts their provider
 * calls and drives their turns beside the set run's worker, and reports what it drove (and the contact-sheet tiles of
 * its pictures) in a result file the set run reads when the process ended.
 *
 * Process state of the set run, never serialized or persisted, and therefore not a DDD value object.
 */
class AgentToolRunSetHelperRunner
{
    /** @var bool Whether the set run read the runner's result (its process ended) */
    public bool $isResultTaken = false;

    public function __construct(
        /** @var Process The runner's console process */
        public Process $process,
        /** @var string The file the runner writes its result to (below the system's temporary directory) */
        public string $resultFilePath
    ) {
    }

    /** Whether the runner's process still runs */
    public function isRunning(): bool
    {
        return !$this->isResultTaken && $this->process->isRunning();
    }
}
