<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProviderInterface;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProvidersService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * {@see AgentBackgroundJobsService} on the real database for the database test: the providers are the given ones, the
 * check messages and realtime ticks are recorded instead of sent, the account is not switched, the report is the
 * service's own ({@see AgentBackgroundJobNotificationsServiceWithRecordedResume}).
 */
class AgentBackgroundJobsServiceWithRecordedDispatches extends AgentBackgroundJobsService
{
    /** @var array<int, array{agentBackgroundJobId: int, nextCheckAt: string, delaySeconds: int}> */
    public array $dispatchedCheckMessages = [];

    public AgentBackgroundJobProvidersService $agentBackgroundJobProvidersService;

    public AgentBackgroundJobNotificationsServiceWithRecordedResume $agentBackgroundJobNotificationsService;

    public function __construct(AgentBackgroundJobProviderInterface ...$agentBackgroundJobProviders)
    {
        $this->agentBackgroundJobProvidersService = new AgentBackgroundJobProvidersService();
        $this->agentBackgroundJobProvidersService->setAgentBackgroundJobProviders($agentBackgroundJobProviders);
        $this->agentBackgroundJobNotificationsService = new AgentBackgroundJobNotificationsServiceWithRecordedResume($this);
    }

    protected function providersService(): AgentBackgroundJobProvidersService
    {
        return $this->agentBackgroundJobProvidersService;
    }

    protected function notificationsService(): AgentBackgroundJobNotificationsService
    {
        return $this->agentBackgroundJobNotificationsService;
    }

    protected function dispatchCheckMessage(AgentBackgroundJob $agentBackgroundJob, DateTime $nextCheckAt, int $delaySeconds): void
    {
        $this->dispatchedCheckMessages[] = ['agentBackgroundJobId' => (int)$agentBackgroundJob->id, 'nextCheckAt' => $this->formatMoment($nextCheckAt), 'delaySeconds' => $delaySeconds];
    }

    protected function publishRunningStatusOfRoot(int $rootConversationId): void
    {
    }

    protected function actAsAccountOfJob(AgentBackgroundJob $agentBackgroundJob): void
    {
    }
}
