<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGateOutcome;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolExecutionTimeoutException;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The in-turn fallbacks of a background tool call run under the turn's time limit: a body that outlasts it
 * ends with the timeout the dispatch answers FAILED, like any call of the turn.
 */
class InTurnFallbackUnderTheTurnsAlarmTest extends UnitTestCase
{
    public function testABodyThatOutlastsTheLimitEndsWithTheTimeout(): void
    {
        if (!function_exists('pcntl_alarm')) {
            self::markTestSkipped('pcntl is not available');
        }
        $toolCallBackgroundJobsService = new class extends AgentToolCallBackgroundJobsService {
            public function __construct()
            {
            }

            public function runFallback(ToolCall $toolCall): ToolResult
            {
                $conversation = AIConversation::newInstance();
                return $this->executeAfterGatesInTurnUnderTheTurnsAlarm($toolCall, $conversation, MCPToolGateOutcome::passed(MCPToolGatePass::create('Some\\Package', [], null, null, null, null)));
            }

            protected function findTurnTimeoutSeconds(string $toolName, AIConversation $conversation): int
            {
                return 1;
            }

            protected function executionService(): AgentToolCallExecutionService
            {
                return new class extends AgentToolCallExecutionService {
                    public function __construct()
                    {
                    }

                    public function executeToolCallAfterGatesInTurn(ToolCall $toolCall, AIConversation $conversation, MCPToolGateOutcome $mCPToolGateOutcome): ToolResult
                    {
                        $endsAt = microtime(true) + 3;
                        while (microtime(true) < $endsAt) {
                            usleep(10_000);
                        }
                        return new ToolResult('too late', false);
                    }
                };
            }
        };
        $toolCall = new ToolCall();
        $toolCall->name = 'readDocuments';

        $this->expectException(AgentToolExecutionTimeoutException::class);
        $toolCallBackgroundJobsService->runFallback($toolCall);
    }
}
