<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentWakingWork;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;

/** The waking work of the short wait: one scripted answer per question (the last one repeats); one unreported job when it runs. */
class ShortWaitWakingWorkServiceDouble extends AgentWakingWorkService
{
    /** @var bool[] */
    public array $answers = [false];

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function hasUnfinishedWorkThatWakes(AIConversation $conversation): bool
    {
        return count($this->answers) > 1 ? array_shift($this->answers) : $this->answers[0];
    }

    public function findWakingWork(AIConversation $conversation): AgentWakingWork
    {
        $unreportedBackgroundJobs = AgentBackgroundJobs::newInstance();
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->id = 12;
        $unreportedBackgroundJobs->add($agentBackgroundJob);
        return AgentWakingWork::create(false, $unreportedBackgroundJobs);
    }
}
