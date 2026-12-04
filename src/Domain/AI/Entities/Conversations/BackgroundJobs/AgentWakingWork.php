<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The answer of the shared question as information
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService::findWakingWork()}): does a
 * sub-agent run that resumes this conversation still run, and which background jobs whose end wakes it are unreported
 * (only {@see AgentBackgroundJob::DELIVERY_RESUME}; always empty for a delegation child). Read by "Still running", the
 * answer of `wait_for_sub_agents` and the state note.
 *
 * @phpstan-consistent-constructor
 */
class AgentWakingWork extends ValueObject
{
    /** @var bool A sub-agent of the conversation has an unfinished run whose end resumes it */
    public bool $hasUnfinishedSubAgentRun = false;

    /** @var AgentBackgroundJobs The unreported jobs of the root whose end wakes it */
    public AgentBackgroundJobs $unreportedBackgroundJobs;

    public function __construct()
    {
        parent::__construct();
        $this->unreportedBackgroundJobs = AgentBackgroundJobs::newInstance();
    }

    public static function create(bool $hasUnfinishedSubAgentRun, AgentBackgroundJobs $unreportedBackgroundJobs): static
    {
        $agentWakingWork = new static();
        $agentWakingWork->hasUnfinishedSubAgentRun = $hasUnfinishedSubAgentRun;
        $agentWakingWork->unreportedBackgroundJobs = $unreportedBackgroundJobs;
        return $agentWakingWork;
    }

    /** Whether anything still runs whose end wakes the conversation. */
    public function hasAny(): bool
    {
        return $this->hasUnfinishedSubAgentRun || $this->hasUnreportedBackgroundJob();
    }

    public function hasUnreportedBackgroundJob(): bool
    {
        return $this->unreportedBackgroundJobs->count() > 0;
    }
}
