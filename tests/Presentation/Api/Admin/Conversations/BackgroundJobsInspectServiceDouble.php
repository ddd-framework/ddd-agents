<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;

/** The inspect service answering the conversation and its background jobs from what the test scripted; reads nothing. */
class BackgroundJobsInspectServiceDouble extends AgentConversationInspectService
{
    public ?AIConversation $conversation = null;

    public AgentBackgroundJobs $backgroundJobs;

    /** @var array<int, array{0: int, 1: bool}> The calls of the job read: conversation id and whether the rights were lifted */
    public array $backgroundJobsCalls = [];

    public function __construct()
    {
        $this->backgroundJobs = AgentBackgroundJobs::newInstance();
    }

    public function findConversation(int $aiConversationId, bool $liftRights): ?AIConversation
    {
        return $this->conversation !== null && (int)$this->conversation->id === $aiConversationId ? $this->conversation : null;
    }

    public function findBackgroundJobs(AIConversation $conversation, bool $liftRights): AgentBackgroundJobs
    {
        $this->backgroundJobsCalls[] = [(int)$conversation->id, $liftRights];
        return $this->backgroundJobs;
    }
}
