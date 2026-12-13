<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Services\Drives\AgentWorkspacePicturesService;
use Throwable;

/** The workspace pictures without the pause between tries; the pauses and the logged failures are recorded. */
class AgentWorkspacePicturesServiceWithoutPauseDouble extends AgentWorkspacePicturesService
{
    /** @var int[] */
    public array $pausesMilliseconds = [];

    /** @var Throwable[] */
    public array $loggedFailures = [];

    protected function pauseBeforeNextWorkspaceRead(int $pauseMilliseconds): void
    {
        $this->pausesMilliseconds[] = $pauseMilliseconds;
    }

    protected function logWorkspaceReadThatKeptFailing(?Throwable $lastFailure, string $path): void
    {
        if ($lastFailure !== null) {
            $this->loggedFailures[] = $lastFailure;
        }
    }
}
