<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\Base\Entities\Entity;

/**
 * The background-jobs service with the reads and the owner's stop answered from what the test scripted; writes
 * nothing. The stop answers {@see $stopAnswer} and records its arguments; a read after the stop answers the job with
 * {@see $stateAfterStop}.
 */
class BackgroundJobsServiceDouble extends AgentBackgroundJobsService
{
    /** @var AgentBackgroundJob[] The jobs the caller may read, by id */
    public array $jobsById = [];

    /** @var bool What the owner's stop answers */
    public bool $stopAnswer = true;

    /** @var string|null The state a read answers once the stop ran (the row as another writer left it) */
    public ?string $stateAfterStop = null;

    /** @var array<int, array{0: AIConversation, 1: AgentBackgroundJob}> The calls of the owner's stop */
    public array $ownerStopCalls = [];

    /** @var AgentBackgroundJob[] What the unreported read answers */
    public array $unreportedJobs = [];

    /** @var AIConversation[] The roots the unreported read was asked for */
    public array $askedUnreportedRoots = [];

    /** @var AgentBackgroundJob[] What the read of a root's jobs answers */
    public array $jobsOfRoot = [];

    /** @var array<int, array{0: int, 1: int}> The calls of the read of a root's jobs: root id and limit */
    public array $jobsOfRootCalls = [];

    public function __construct()
    {
    }

    public function find(string|int|null $entityId, bool $useEntityRegistrCache = true): ?Entity
    {
        $agentBackgroundJob = $this->jobsById[(int)$entityId] ?? null;
        if ($agentBackgroundJob instanceof AgentBackgroundJob && $this->ownerStopCalls !== [] && $this->stateAfterStop !== null) {
            $agentBackgroundJob = clone $agentBackgroundJob;
            $agentBackgroundJob->state = $this->stateAfterStop;
        }
        return $agentBackgroundJob;
    }

    public function stopJobByOwner(AIConversation $rootConversation, AgentBackgroundJob $agentBackgroundJob): bool
    {
        $this->ownerStopCalls[] = [$rootConversation, $agentBackgroundJob];
        return $this->stopAnswer;
    }

    public function findUnreportedJobsOfRootConversation(AIConversation $rootConversation): AgentBackgroundJobs
    {
        $this->askedUnreportedRoots[] = $rootConversation;
        $agentBackgroundJobs = AgentBackgroundJobs::newInstance();
        $agentBackgroundJobs->add(...$this->unreportedJobs);
        return $agentBackgroundJobs;
    }

    public function findJobsOfRootConversation(AIConversation $rootConversation, int $limit = 20): AgentBackgroundJobs
    {
        $this->jobsOfRootCalls[] = [(int)$rootConversation->id, $limit];
        $agentBackgroundJobs = AgentBackgroundJobs::newInstance();
        $agentBackgroundJobs->add(...$this->jobsOfRoot);
        return $agentBackgroundJobs;
    }
}
