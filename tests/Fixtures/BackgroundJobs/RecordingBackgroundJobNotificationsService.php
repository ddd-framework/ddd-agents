<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;

/**
 * The report of a job's end for tests of {@see AgentBackgroundJobsServiceWithInMemoryRows}: stamps the job through the
 * jobs service (the exactly-once compare-and-set) and records each call with whether it won; no conversation, no row.
 */
class RecordingBackgroundJobNotificationsService extends AgentBackgroundJobNotificationsService
{
    /** @var array<int, array{agentBackgroundJobId: int, reportKind: string, stamped: bool, state: string|null, hasOutcome: bool}> */
    public array $notifications = [];

    public function __construct(public AgentBackgroundJobsService $agentBackgroundJobsService)
    {
    }

    public function notifyRootOfJobEnd(AgentBackgroundJob $agentBackgroundJob, string $reportKind = AgentBackgroundJob::REPORT_KIND_NOTIFICATION): bool
    {
        $stamped = $this->agentBackgroundJobsService->stampJobReported($agentBackgroundJob, $reportKind, $this->agentBackgroundJobsService->createNow());
        $this->notifications[] = [
            'agentBackgroundJobId' => (int)$agentBackgroundJob->id,
            'reportKind' => $reportKind,
            'stamped' => $stamped,
            'state' => $agentBackgroundJob->state ?? null,
            'hasOutcome' => ($agentBackgroundJob->outcome ?? null) !== null,
        ];
        return $stamped;
    }

    protected function jobsService(): AgentBackgroundJobsService
    {
        return $this->agentBackgroundJobsService;
    }
}
