<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProvidersService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use Throwable;

/**
 * {@see AgentBackgroundJobNotificationsService} over {@see AgentBackgroundJobsServiceWithInMemoryRows}: the root and its
 * sub-agent records are given, the pauses of the synchronous wait move the clock, the report of one job is recorded
 * (it stamps through the jobs service) unless {@see $notifyThroughTheService} lets the service's own path run.
 */
class AgentBackgroundJobNotificationsServiceWithDoubles extends AgentBackgroundJobNotificationsService
{
    public DelegationSubAgentRecords $subAgentRecordsOfRoot;

    public ?AIConversation $storedRootConversation = null;

    /** @var int[] The pauses of the synchronous wait, in seconds */
    public array $pausedSeconds = [];

    /** @var array<int, array{agentBackgroundJobId: int, reportKind: string, hadOutcome: bool}> */
    public array $notifiedJobs = [];

    public bool $notifyThroughTheService = false;

    /** @var string[] */
    public array $loggedFailures = [];

    public function __construct(public AgentBackgroundJobsServiceWithInMemoryRows $agentBackgroundJobsService)
    {
        $this->subAgentRecordsOfRoot = new DelegationSubAgentRecords();
    }

    public function notifyRootOfJobEnd(AgentBackgroundJob $agentBackgroundJob, string $reportKind = AgentBackgroundJob::REPORT_KIND_NOTIFICATION): bool
    {
        if ($this->notifyThroughTheService) {
            return parent::notifyRootOfJobEnd($agentBackgroundJob, $reportKind);
        }
        $this->notifiedJobs[] = [
            'agentBackgroundJobId' => (int)$agentBackgroundJob->id,
            'reportKind' => $reportKind,
            'hadOutcome' => ($agentBackgroundJob->outcome ?? null) !== null,
        ];
        return $this->agentBackgroundJobsService->stampJobReported($agentBackgroundJob, $reportKind, $this->agentBackgroundJobsService->createNow());
    }

    /** The in-process wait of the synchronous drive, opened for the test. */
    public function waitForEndOfJob(AgentBackgroundJob $agentBackgroundJob): ?AgentBackgroundJob
    {
        return $this->waitForEndOfJobInProcess($agentBackgroundJob);
    }

    protected function pauseSeconds(int $seconds): void
    {
        $this->pausedSeconds[] = $seconds;
        $this->agentBackgroundJobsService->advanceSeconds($seconds);
    }

    protected function findStoredConversation(int $conversationId): ?AIConversation
    {
        return $this->storedRootConversation;
    }

    protected function findSubAgentRecordsOfRoot(AIConversation $rootConversation): DelegationSubAgentRecords
    {
        return $this->subAgentRecordsOfRoot;
    }

    protected function actAsAccountOfJob(AgentBackgroundJob $agentBackgroundJob): void
    {
    }

    protected function logFailure(Throwable $failure, string $what, ?AgentBackgroundJob $agentBackgroundJob, array $additionalContext = []): void
    {
        $this->loggedFailures[] = $what . ': ' . $failure->getMessage();
    }

    protected function jobsService(): AgentBackgroundJobsService
    {
        return $this->agentBackgroundJobsService;
    }

    protected function providersService(): AgentBackgroundJobProvidersService
    {
        return $this->agentBackgroundJobsService->agentBackgroundJobProvidersService;
    }
}
