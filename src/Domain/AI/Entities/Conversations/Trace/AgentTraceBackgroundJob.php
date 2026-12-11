<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The background job a tool call started, as the trace shows it at the step of that call
 * ({@see AgentTraceStep::$backgroundJob}): the facts of the job row ({@see AgentBackgroundJob}) without the provider's
 * reference, the workspace and the outcome. Its checks are the two columns {@see $checkCount} and
 * {@see $lastCheckedAt}; its end is the signal step of the notification. Built at the STEPS and the DEBUG level.
 */
class AgentTraceBackgroundJob extends ValueObject
{
    /** @var int|null The id of the job (the number the agent and the owner read: `#12`) */
    public ?int $id = null;

    /** @var string|null The provider's key ({@see AgentBackgroundJob::$kind}: `sandbox.exec`, `timer`, …) */
    public ?string $kind = null;

    /** @var string|null What the owner and the model read about the job */
    public ?string $label = null;

    /** @var string|null The state of the job ({@see AgentBackgroundJob::STATES}) */
    public ?string $state = null;

    /** @var string|null The last reading while it runs ({@see AgentBackgroundJob::LIVE_STATUSES}); null before the first */
    public ?string $liveStatus = null;

    /** @var DateTime|null When the job started */
    public ?DateTime $startedAt = null;

    /** @var DateTime|null When the job ended; null while it runs */
    public ?DateTime $endedAt = null;

    /** @var DateTime|null After it the job ends TIMED_OUT */
    public ?DateTime $deadlineAt = null;

    /** @var DateTime|null The known end of a timer; null otherwise */
    public ?DateTime $dueAt = null;

    /** @var int The checks made so far */
    public int $checkCount = 0;

    /** @var DateTime|null The newest check */
    public ?DateTime $lastCheckedAt = null;

    /** @var string|null How the end was reported ({@see AgentBackgroundJob::REPORT_KINDS}); null while unreported */
    public ?string $reportKind = null;

    /** @var DateTime|null When the end was reported */
    public ?DateTime $reportedAt = null;

    /**
     * The facts of a job row; never its reference, its workspace or its outcome.
     *
     * @param AgentBackgroundJob $agentBackgroundJob
     * @return static
     */
    public static function fromBackgroundJob(AgentBackgroundJob $agentBackgroundJob): static
    {
        $agentTraceBackgroundJob = new static();
        $agentTraceBackgroundJob->id = $agentBackgroundJob->id ?? null;
        $agentTraceBackgroundJob->kind = $agentBackgroundJob->kind ?? null;
        $agentTraceBackgroundJob->label = $agentBackgroundJob->label ?? null;
        $agentTraceBackgroundJob->state = $agentBackgroundJob->state ?? null;
        // a terminal state wins over a stale last reading
        $agentTraceBackgroundJob->liveStatus = $agentBackgroundJob->hasEnded() ? null : ($agentBackgroundJob->liveStatus ?? null);
        $agentTraceBackgroundJob->startedAt = $agentBackgroundJob->startedAt ?? null;
        $agentTraceBackgroundJob->endedAt = $agentBackgroundJob->endedAt ?? null;
        $agentTraceBackgroundJob->deadlineAt = $agentBackgroundJob->deadlineAt ?? null;
        $agentTraceBackgroundJob->dueAt = $agentBackgroundJob->dueAt ?? null;
        $agentTraceBackgroundJob->checkCount = (int)($agentBackgroundJob->checkCount ?? 0);
        $agentTraceBackgroundJob->lastCheckedAt = $agentBackgroundJob->lastCheckedAt ?? null;
        $agentTraceBackgroundJob->reportKind = $agentBackgroundJob->reportKind ?? null;
        $agentTraceBackgroundJob->reportedAt = $agentBackgroundJob->reportedAt ?? null;
        return $agentTraceBackgroundJob;
    }
}
