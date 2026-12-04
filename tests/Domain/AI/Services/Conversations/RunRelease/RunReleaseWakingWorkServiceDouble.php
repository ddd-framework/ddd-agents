<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentWakingWork;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;

/**
 * The shared question of the release stage: whether work whose end wakes the conversation still runs is scripted
 * (default: nothing runs — the behaviour of a conversation without sub-agents and jobs); every question is counted.
 */
class RunReleaseWakingWorkServiceDouble extends AgentWakingWorkService
{
    /** The scripted answer: work whose end wakes the conversation still runs. */
    public bool $wakingWorkRuns = false;

    /** @var string[] One entry per question asked: the method name and the conversation id. */
    public array $questions = [];

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function hasUnfinishedWorkThatWakes(AIConversation $conversation): bool
    {
        $this->questions[] = 'hasUnfinishedWorkThatWakes ' . ($conversation->id ?? 'none');
        return $this->wakingWorkRuns;
    }

    public function hasUnfinishedWorkThatWakesWithoutThrowing(AIConversation $conversation): bool
    {
        $this->questions[] = 'hasUnfinishedWorkThatWakesWithoutThrowing ' . ($conversation->id ?? 'none');
        return $this->wakingWorkRuns;
    }

    public function hasUnfinishedWorkThatWakesWithinItsDeadlineWithoutThrowing(AIConversation $conversation): bool
    {
        $this->questions[] = 'hasUnfinishedWorkThatWakesWithinItsDeadlineWithoutThrowing ' . ($conversation->id ?? 'none');
        return $this->wakingWorkRuns;
    }

    public function findWakingWork(AIConversation $conversation): AgentWakingWork
    {
        $this->questions[] = 'findWakingWork ' . ($conversation->id ?? 'none');
        return AgentWakingWork::create($this->wakingWorkRuns, AgentBackgroundJobs::newInstance());
    }
}
