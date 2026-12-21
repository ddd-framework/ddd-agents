<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\WriteToolCalls;

use DDD\Domain\AI\Entities\Conversations\WriteToolCalls\AgentWriteToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Services\Conversations\WriteToolCalls\AgentWriteToolCallsService;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The audit row of a writing tool call: a long text argument is stored as its length, the reason argument is kept;
 * which effects leave a row; what a finished call did.
 */
class AgentWriteToolCallTest extends UnitTestCase
{
    public function testALongTextIsStoredAsItsLengthAndTheReasonIsKept(): void
    {
        $longText = str_repeat('x', 300);
        $agentWriteToolCall = AgentWriteToolCall::forFinishedCall(7, 'updateOrder', MCPToolEffect::WRITE, ['orderId' => 12, 'note' => $longText, 'lines' => [['text' => $longText]], 'reason' => ' customer asked '], AgentWriteToolCall::OUTCOME_APPLIED, 33, 120, null);
        self::assertSame('{"orderId":12,"note":"<text, 300 characters>","lines":[{"text":"<text, 300 characters>"}],"reason":" customer asked "}', $agentWriteToolCall->argumentsSummary);
        self::assertSame('customer asked', $agentWriteToolCall->reason);
        self::assertSame(33, $agentWriteToolCall->conversationId);
    }

    public function testReadsAndWorkspaceChangesLeaveNoRowAndAnUndeclaredToolDoes(): void
    {
        self::assertFalse(AgentWriteToolCallsService::isAuditedEffect(MCPToolEffect::READ));
        self::assertFalse(AgentWriteToolCallsService::isAuditedEffect(MCPToolEffect::WORKSPACE));
        self::assertTrue(AgentWriteToolCallsService::isAuditedEffect(MCPToolEffect::WRITE));
        self::assertTrue(AgentWriteToolCallsService::isAuditedEffect(null));
    }

    public function testTheOutcomeIsReadOffTheResult(): void
    {
        self::assertSame(AgentWriteToolCall::OUTCOME_FAILED, AgentWriteToolCallsService::describeOutcomeOfFinishedCall(null, \RuntimeException::class));
        self::assertSame(AgentWriteToolCall::OUTCOME_FAILED, AgentWriteToolCallsService::describeOutcomeOfFinishedCall(MCPToolResponse::error('internal'), null));
        self::assertSame(AgentWriteToolCall::OUTCOME_REFUSED, AgentWriteToolCallsService::describeOutcomeOfFinishedCall(MCPToolResponse::finalRefusal('locked'), null));
        self::assertSame(AgentWriteToolCall::OUTCOME_NO_CHANGE, AgentWriteToolCallsService::describeOutcomeOfFinishedCall(MCPToolResponse::success('same', ['applied' => false]), null));
        self::assertSame(AgentWriteToolCall::OUTCOME_APPLIED, AgentWriteToolCallsService::describeOutcomeOfFinishedCall(MCPToolResponse::success('saved', ['applied' => true]), null));
    }
}
