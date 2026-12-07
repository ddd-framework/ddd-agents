<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\Common\Entities\Files\Sources\FileContent;
use DDD\Domain\Common\Entities\Files\Sources\FileFacts;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeToolCallScopeMCPPackage;
use DDD\Tests\Agents\Presentation\Services\Probes\ToolCallScopeToolExecutor;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The executor names the running agent tool call while the tool body runs and ends it after, so a port without call
 * context (a file source) reads it; what a reader kept for the call never outlives it.
 */
class MCPToolExecutorToolCallScopeTest extends UnitTestCase
{
    public function testTheBodyRunsInsideItsCallAndNothingOutlivesIt(): void
    {
        $executor = new ToolCallScopeToolExecutor();
        ProbeToolCallScopeMCPPackage::$agentToolCallScopeService = $executor->testToolCallScopeService;
        ProbeToolCallScopeMCPPackage::$sawItsOwnCall = null;

        $executor->callTool('probeReadRunningToolCall', [], [ProbeToolCallScopeMCPPackage::class], null, false, new AgentToolCallProvenance(toolName: 'probeReadRunningToolCall'));

        self::assertTrue(ProbeToolCallScopeMCPPackage::$sawItsOwnCall);
        self::assertNull($executor->testToolCallScopeService->findRunningToolCallProvenance(), 'left after the body');
    }

    public function testANestedCallRestoresTheOuterOneAndRememberedObjectsEndWithTheirCall(): void
    {
        $executor = new ToolCallScopeToolExecutor();
        $agentToolCallScopeService = $executor->testToolCallScopeService;
        $agentToolCallScopeService->rememberForToolCall('mailAttachment:1', FileContent::fromFactsAndContent(new FileFacts(), 'x'));
        self::assertNull($agentToolCallScopeService->findRememberedForToolCall('mailAttachment:1'), 'outside a call nothing is kept');

        $outerProvenance = new AgentToolCallProvenance(conversationId: 1);
        $agentToolCallScopeService->enterToolCall($outerProvenance);
        foreach (['1', '2', '3'] as $referenceId) {
            $agentToolCallScopeService->rememberForToolCall('mailAttachment:' . $referenceId, FileContent::fromFactsAndContent(new FileFacts(), $referenceId), 'mailAttachment:', 2);
        }
        self::assertNull($agentToolCallScopeService->findRememberedForToolCall('mailAttachment:1'), 'the oldest goes first');
        self::assertNotNull($agentToolCallScopeService->findRememberedForToolCall('mailAttachment:3'));

        $outerOfInner = $agentToolCallScopeService->enterToolCall(new AgentToolCallProvenance(conversationId: 2));
        self::assertSame($outerProvenance, $outerOfInner);
        self::assertNull($agentToolCallScopeService->findRememberedForToolCall('mailAttachment:3'), 'another call reads nothing of the outer one');
        $agentToolCallScopeService->leaveToolCall($outerOfInner);
        self::assertSame($outerProvenance, $agentToolCallScopeService->findRunningToolCallProvenance());
    }
}
