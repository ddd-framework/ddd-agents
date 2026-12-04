<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\DispatchTable;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobAdmission;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobStart;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Exceptions\Conversations\AgentBackgroundJobRefusedException;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Infrastructure\Base\DateTime\DateTime;

/** The core's job service, in memory: answers the jobs it was given and records every start and stop. */
class DispatchBackgroundJobsServiceDouble extends AgentBackgroundJobsService
{
    public AgentBackgroundJobs $unreportedJobs;

    public AgentBackgroundJobs $newestJobs;

    public ?int $newestJobsLimit = null;

    /** @var array<int, array{0: AgentToolCallProvenance, 1: AgentBackgroundJobStart}> */
    public array $startedJobs = [];

    /** @var string[] */
    public array $calls = [];

    public ?string $refusal = null;

    public ?AgentBackgroundJob $stoppableJob = null;

    public function findUnreportedJobsOfRootConversation(AIConversation $rootConversation): AgentBackgroundJobs
    {
        $this->calls[] = 'findUnreportedJobsOfRootConversation';
        return $this->unreportedJobs;
    }

    public function findJobsOfRootConversation(AIConversation $rootConversation, int $limit = 20): AgentBackgroundJobs
    {
        $this->calls[] = 'findJobsOfRootConversation';
        $this->newestJobsLimit = $limit;
        return $this->newestJobs;
    }

    public function startJob(AgentToolCallProvenance $agentToolCallProvenance, AgentBackgroundJobStart $agentBackgroundJobStart): AgentBackgroundJob
    {
        if ($this->refusal !== null) {
            throw new AgentBackgroundJobRefusedException(AgentBackgroundJobAdmission::refused(AgentBackgroundJobAdmission::REFUSAL_REASON_TOO_MANY_JOBS, $this->refusal));
        }
        $this->startedJobs[] = [$agentToolCallProvenance, $agentBackgroundJobStart];
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->id = 41;
        $agentBackgroundJob->kind = $agentBackgroundJobStart->kind;
        $agentBackgroundJob->label = $agentBackgroundJobStart->label;
        return $agentBackgroundJob;
    }

    public function stopJobByAgent(AIConversation $rootConversation, int $agentBackgroundJobId): ?AgentBackgroundJob
    {
        $this->calls[] = 'stopJobByAgent:' . $agentBackgroundJobId;
        if ($this->stoppableJob === null || (int)$this->stoppableJob->id !== $agentBackgroundJobId) {
            return null;
        }
        $this->stoppableJob->state = AgentBackgroundJob::STATE_CANCELLED;
        $this->stoppableJob->startedAt = new DateTime('-95 seconds');
        $this->stoppableJob->endedAt = new DateTime();
        return $this->stoppableJob;
    }
}
