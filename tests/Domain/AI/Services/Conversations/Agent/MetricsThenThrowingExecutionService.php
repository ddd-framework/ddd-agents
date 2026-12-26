<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;

/** @internal the loop's execution with an executor that reports a metric, then throws */
class MetricsThenThrowingExecutionService extends AgentToolCallExecutionService
{
    public function __construct()
    {
    }

    /** The conversation of this test is open: no row is read for the private mark */
    protected function isConversationContentPrivateForRecorders(AIConversation $conversation): bool
    {
        return false;
    }

    /** The execution with its records for a call that passed its refusals (the throwing executor is no loaded package) */
    public function runPassedToolCall(ToolCall $toolCall, AIConversation $conversation): ToolResult
    {
        $agentToolCallProvenance = new AgentToolCallProvenance(conversationId: $conversation->id ?? null, toolName: $toolCall->name, conversation: $conversation);
        $agentToolCallProvenance->toolCallId = $toolCall->toolCallId;
        return $this->runToolCallWithExecutionRecords($toolCall, $conversation, $agentToolCallProvenance, [], null);
    }

    protected function findToolExecutor(): MCPToolExecutorService
    {
        return new MetricsThenThrowingToolExecutor();
    }
}
