<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Domain\AI\Entities\UsageLogs\AIUsageEnvelopeContext;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallScopeService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;

/** The executor on a call scope of the test, without a usage envelope (no signed-in account in a unit test) */
class ToolCallScopeToolExecutor extends MCPToolExecutorService
{
    public AgentToolCallScopeService $testToolCallScopeService;

    public function __construct()
    {
        $this->testToolCallScopeService = new AgentToolCallScopeService();
    }

    protected function getAgentToolCallScopeService(): AgentToolCallScopeService
    {
        return $this->testToolCallScopeService;
    }

    protected function openToolCallEnvelopeUnlessOneIsActive(): ?AIUsageEnvelopeContext
    {
        return null;
    }
}
