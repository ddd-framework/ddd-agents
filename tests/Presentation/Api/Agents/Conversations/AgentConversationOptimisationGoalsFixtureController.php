<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationOptimisationGoalsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationReadsTrait;

/** A consuming application's chat controller that mounts the optimisation goals beside its reads, with the default hook. */
class AgentConversationOptimisationGoalsFixtureController
{
    use AgentConversationReadsTrait, AgentConversationOptimisationGoalsTrait;

    protected function authorizeConversationAccess(): void
    {
    }
}
