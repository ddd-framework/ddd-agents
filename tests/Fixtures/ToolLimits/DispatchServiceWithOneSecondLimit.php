<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\ToolLimits;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallDispatchService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;

/** The dispatch's execution under a limit of one second, with the given execution service */
class DispatchServiceWithOneSecondLimit extends AgentToolCallDispatchService
{
    public function __construct(public AgentToolCallExecutionService $agentToolCallExecutionService)
    {
    }

    public function runExecution(ToolCall $toolCall, AIConversation $conversation): ToolResult
    {
        return $this->executeToolCall($toolCall, $conversation);
    }

    public function toolExecutionTimeoutSeconds(string $toolName, AIConversation $conversation): int
    {
        return 1;
    }

    protected function toolCallExecutionService(): AgentToolCallExecutionService
    {
        return $this->agentToolCallExecutionService;
    }
}
