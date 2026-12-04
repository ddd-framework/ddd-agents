<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;

/**
 * The background jobs of a stage without a database: whether the root has a job is scripted (default: none — a
 * conversation of before the jobs), the stamp of a stopped conversation answers the scripted jobs, and every stamp and
 * cancel is recorded in order.
 */
class RunReleaseBackgroundJobsServiceDouble extends AgentBackgroundJobsService
{
    /** The scripted answer of {@see hasJobOfRootConversation()}. */
    public bool $hasJob = false;

    /** The jobs the stamp of a stopped conversation answers (those that were RUNNING). */
    public ?AgentBackgroundJobs $runningJobsToStamp = null;

    /** @var string[] One entry per stamp or cancel, in order. */
    public array $calls = [];

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function hasJobOfRootConversation(AIConversation $rootConversation): bool
    {
        return $this->hasJob;
    }

    public function stampJobsOfStoppedConversationEndedAndReported(AIConversation $conversation, DateTime $at, string $reportKind): AgentBackgroundJobs
    {
        $this->calls[] = 'stamp ' . ($conversation->id ?? 'none') . ' ' . $reportKind;
        return $this->runningJobsToStamp ?? AgentBackgroundJobs::newInstance();
    }

    public function cancelWorkOfJobsAfterCommit(AgentBackgroundJobs $agentBackgroundJobs): void
    {
        $this->calls[] = 'cancelWork ' . $agentBackgroundJobs->count();
    }
}
