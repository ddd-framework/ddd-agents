<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProvidersService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;

/**
 * The real report on the database, for the database test: the resume of the root and the realtime ticks are recorded
 * instead of dispatched, the account is not switched; the jobs service is the test's.
 */
class AgentBackgroundJobNotificationsServiceWithRecordedResume extends AgentBackgroundJobNotificationsService
{
    /** @var int[] The roots a resume was dispatched for */
    public array $resumedRootIds = [];

    /** @var AIConversation|null The root the read before the fence answers (a copy read before a delete); null: the stored row */
    public ?AIConversation $rootReadBeforeTheFence = null;

    public function __construct(public AgentBackgroundJobsServiceWithRecordedDispatches $agentBackgroundJobsService)
    {
    }

    protected function findStoredConversation(int $conversationId): ?AIConversation
    {
        return $this->rootReadBeforeTheFence ?? parent::findStoredConversation($conversationId);
    }

    protected function resumeRootForNotification(AIConversation $rootConversation, AIConversation $storedRootConversation): void
    {
        $this->resumedRootIds[] = (int)$rootConversation->id;
    }

    protected function publishRunningStatusWhileWorkWakes(AIConversation $storedRootConversation): void
    {
    }

    protected function actAsAccountOfJob(AgentBackgroundJob $agentBackgroundJob): void
    {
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
