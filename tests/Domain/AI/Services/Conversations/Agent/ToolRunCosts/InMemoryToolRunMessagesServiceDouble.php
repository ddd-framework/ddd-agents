<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolRunCosts;

use DDD\Presentation\Mcp\Agents\AgentConsoleStream;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;

/** The rows of a tool run stay in memory: a persist only records the row. */
class InMemoryToolRunMessagesServiceDouble extends AIConversationMessagesService
{
    /** @var AIConversationMessage[] */
    public array $persistedMessages = [];

    public function __construct()
    {
    }

    public function persistMessageUnderRun(
        AgentRun $agentRun,
        AIConversationMessage $message,
        ?AgentConsoleStream $consoleStream = null,
        bool $emitRealtimeSignal = false
    ): void {
        $this->persistedMessages[] = $message;
    }
}
