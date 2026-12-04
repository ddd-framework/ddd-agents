<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentWakingWork;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;

/** The shared question answered from a scripted waking work, every question recorded. */
class ScheduledRunWakingWorkServiceDouble extends AgentWakingWorkService
{
    public ?AgentWakingWork $wakingWork = null;

    /** @var string[] */
    public array $questions = [];

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    /**
     * The scripted waking work (none when the test set nothing).
     *
     * @param AIConversation $conversation
     * @return AgentWakingWork
     */
    public function findWakingWork(AIConversation $conversation): AgentWakingWork
    {
        $this->questions[] = 'findWakingWork ' . ($conversation->id ?? 'none');
        return $this->wakingWork ?? AgentWakingWork::create(false, AgentBackgroundJobs::newInstance());
    }

    /**
     * Whether the scripted waking work holds anything.
     *
     * @param AIConversation $conversation
     * @return bool
     */
    public function hasUnfinishedWorkThatWakes(AIConversation $conversation): bool
    {
        $this->questions[] = 'hasUnfinishedWorkThatWakes ' . ($conversation->id ?? 'none');
        return ($this->wakingWork ?? null)?->hasAny() ?? false;
    }
}
