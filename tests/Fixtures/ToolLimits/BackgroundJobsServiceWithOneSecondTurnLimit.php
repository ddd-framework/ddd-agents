<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\ToolLimits;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGateOutcome;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;

/** The in-turn fallback of a background tool call under a limit of one second, with the given execution service */
class BackgroundJobsServiceWithOneSecondTurnLimit extends AgentToolCallBackgroundJobsService
{
    public function __construct(public AgentToolCallExecutionService $agentToolCallExecutionService)
    {
    }

    public function runFallback(ToolCall $toolCall): ToolResult
    {
        return $this->executeAfterGatesInTurnUnderTheTurnsAlarm($toolCall, AIConversation::newInstance(), MCPToolGateOutcome::passed(MCPToolGatePass::create('Some\\Package', [], null, null, null, null)));
    }

    protected function findTurnTimeoutSeconds(string $toolName, AIConversation $conversation): int
    {
        return 1;
    }

    protected function executionService(): AgentToolCallExecutionService
    {
        return $this->agentToolCallExecutionService;
    }
}
