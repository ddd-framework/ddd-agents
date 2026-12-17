<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundCopies;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;

/**
 * The background tool calls of the copy tests without a database: a continuation is recorded and answered with a job
 * (or refused), the progress a body records and the stop it reads are in memory.
 */
class RecordingContinuationBackgroundJobsService extends AgentToolCallBackgroundJobsService
{
    /** @var bool Whether a continuation is admitted (false: the caller copies in the turn) */
    public bool $admitsContinuation = true;

    /** @var array<int, array<array-key, mixed>> The arguments of every continuation, in order */
    public array $continuationArguments = [];

    /** @var string[] The package classes of every continuation */
    public array $continuationPackageClasses = [];

    /** @var int[] The limits of every continuation */
    public array $continuationLimitSeconds = [];

    /** @var string[] Every progress note recorded */
    public array $progressNotes = [];

    /** @var int After this many progress notes the job counts as stopped; null = never */
    public ?int $stoppedAfterProgressNotes = null;

    public function __construct()
    {
    }

    public function continueCallAsBackgroundJob(AgentToolCallProvenance $agentToolCallProvenance, string $toolPackageClass, array $continuationArguments, int $limitSeconds): ?AgentBackgroundJob
    {
        if (!$this->admitsContinuation) {
            return null;
        }
        $this->continuationArguments[] = $continuationArguments;
        $this->continuationPackageClasses[] = $toolPackageClass;
        $this->continuationLimitSeconds[] = $limitSeconds;
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->id = 41;
        $agentToolCallProvenance->continuedAsBackgroundJobId = 41;
        return $agentBackgroundJob;
    }

    public function recordProgressOfRunningBody(string $progressNote): void
    {
        $this->progressNotes[] = $progressNote;
    }

    public function isRunningBodyStopped(): bool
    {
        return $this->stoppedAfterProgressNotes !== null && count($this->progressNotes) >= $this->stoppedAfterProgressNotes;
    }

    public function findJobOfRunningBody(): ?AgentBackgroundJob
    {
        return null;
    }
}
