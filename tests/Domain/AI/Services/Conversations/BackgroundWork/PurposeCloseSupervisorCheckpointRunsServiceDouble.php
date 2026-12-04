<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\Agent\SupervisorCheckpointRunsService;

/** The supervisor of the purpose-close stage: no supervisor work is pending. */
class PurposeCloseSupervisorCheckpointRunsServiceDouble extends SupervisorCheckpointRunsService
{
    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function supervisorWorkIsPendingFor(AIConversation $conversation): bool
    {
        return false;
    }
}
