<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\DispatchTable;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;

/** The dispatch with the core's job service and the owner's newest message given by the test. */
class DispatchBackgroundWorkDispatchServiceDouble extends DispatchTableDispatchServiceDouble
{
    public DispatchBackgroundJobsServiceDouble $jobsServiceDouble;

    public ?int $newestOwnerTextMessageId = null;

    protected function backgroundJobsService(): AgentBackgroundJobsService
    {
        return $this->jobsServiceDouble;
    }

    protected function findNewestOwnerTextMessageId(AIConversation $conversation): ?int
    {
        return $this->newestOwnerTextMessageId;
    }
}
