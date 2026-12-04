<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Services\Conversations\Agent\AgentReasoningEffortDecisionsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The reasoning-effort question counts a failure of the previous turn only when the tool ran and failed: a refusal for
 * now (a limit of running jobs) is no such failure, like the loop's own refusals and gates.
 */
class ReasoningEffortVisibleToolFailureTest extends UnitTestCase
{
    public function testARefusalForNowIsNoVisibleFailure(): void
    {
        $failedCall = static::buildFailedCall();
        self::assertTrue(AgentReasoningEffortDecisionsService::isToolFailureVisibleToTheOwner($failedCall));

        $failedCall->wasRefusedTemporarily = true;
        self::assertFalse(AgentReasoningEffortDecisionsService::isToolFailureVisibleToTheOwner($failedCall));

        $gateRefusal = static::buildFailedCall();
        $gateRefusal->wasRefusedByGate = true;
        self::assertFalse(AgentReasoningEffortDecisionsService::isToolFailureVisibleToTheOwner($gateRefusal));
    }

    protected static function buildFailedCall(): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->name = 'shell';
        $toolCall->status = AIConversationMessage::STATUS_FAILED;
        $toolCall->executionStartedAt = '2026-12-04 18:00:00';
        return $toolCall;
    }
}
