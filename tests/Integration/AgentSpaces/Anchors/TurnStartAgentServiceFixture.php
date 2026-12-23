<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\Anchors;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;

/** The turn start of the agent service without a drive: the run claim's binding of the turn's initiator */
class TurnStartAgentServiceFixture extends AIConversationAgentService
{
    public function callBindTurnInitiatorOfStartingTurn(AIConversation $conversation): void
    {
        $this->bindTurnInitiatorOfStartingTurn($conversation);
    }
}
