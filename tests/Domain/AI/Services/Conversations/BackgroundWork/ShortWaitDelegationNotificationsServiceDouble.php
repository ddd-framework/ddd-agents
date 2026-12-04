<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationNotificationsService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;

/**
 * The real short wait over scripted edges: a clock that moves one poll per pause, the waiting counts and the waking
 * work as scripted per poll, the messages and claims of the test.
 */
class ShortWaitDelegationNotificationsServiceDouble extends AIConversationDelegationNotificationsService
{
    public int $nowMilliseconds = 0;

    public ?AIConversationMessagesService $messagesServiceOfTheTest = null;

    public ?AIConversationRunClaimsService $runClaimsServiceOfTheTest = null;

    public ?AgentWakingWorkService $wakingWorkServiceOfTheTest = null;

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function findOtherUnreportedBackgroundJobsOfParent(AIConversation $parentConversation): int
    {
        return $this->findUnreportedBackgroundJobsOfParent($parentConversation)->count();
    }

    protected function readMonotonicMilliseconds(): int
    {
        return $this->nowMilliseconds;
    }

    protected function pauseBetweenPolls(): void
    {
        $this->nowMilliseconds += 250;
    }

    protected function messagesService(): AIConversationMessagesService
    {
        return $this->messagesServiceOfTheTest;
    }

    protected function runClaimsService(): AIConversationRunClaimsService
    {
        return $this->runClaimsServiceOfTheTest;
    }

    protected function wakingWorkService(): AgentWakingWorkService
    {
        return $this->wakingWorkServiceOfTheTest;
    }
}
