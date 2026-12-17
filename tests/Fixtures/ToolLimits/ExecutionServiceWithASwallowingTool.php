<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\ToolLimits;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGateOutcome;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Libs\Execution\AgentToolExecutionAlarm;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;

/** The execution of a tool whose body swallows the abort of each target and still returns a result */
class ExecutionServiceWithASwallowingTool extends AgentToolCallExecutionService
{
    public function __construct(public TargetLoopSwallowingTheAbort $targetLoopSwallowingTheAbort, public int $targetCount = 4, public float $secondsPerTarget = 3.0)
    {
    }

    public function executeToolCall(ToolCall $toolCall, AIConversation $conversation): ToolResult
    {
        return $this->runTheBody();
    }

    public function executeToolCallAfterGatesInTurn(ToolCall $toolCall, AIConversation $conversation, MCPToolGateOutcome $mCPToolGateOutcome): ToolResult
    {
        return $this->runTheBody();
    }

    protected function runTheBody(): ToolResult
    {
        try {
            $resultText = $this->targetLoopSwallowingTheAbort->copyTargets($this->targetCount, $this->secondsPerTarget);
        } finally {
            // what the executor does once the body returned or threw
            AgentToolExecutionAlarm::stopRepeatingAfterTheBodyEnded();
        }
        return new ToolResult($resultText, false);
    }
}
