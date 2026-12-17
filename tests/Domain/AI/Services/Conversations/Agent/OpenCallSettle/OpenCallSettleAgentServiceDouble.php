<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\OpenCallSettle;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolRunCosts\InMemoryToolRunMessagesServiceDouble;

/** The agent service with the open-call settle reachable and its writes kept in memory. */
class OpenCallSettleAgentServiceDouble extends AIConversationAgentService
{
    public InMemoryToolRunMessagesServiceDouble $inMemoryMessagesService;

    public function __construct()
    {
        $this->inMemoryMessagesService = new InMemoryToolRunMessagesServiceDouble();
    }

    public function settleOpenToolCallRowsOfEndedChildForTest(AgentRun $agentRun, AIConversation $childConversation): void
    {
        $this->settleOpenToolCallRowsOfEndedChild($agentRun, $childConversation);
    }

    protected function messagesServiceOfOpenCallSettle(): AIConversationMessagesService
    {
        return $this->inMemoryMessagesService;
    }
}
