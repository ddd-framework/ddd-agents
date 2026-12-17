<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Libs\Execution;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolExecutionTimeoutException;
use DDD\Domain\AI\Libs\Execution\AgentToolExecutionAlarm;
use DDD\Tests\Agents\Fixtures\ToolLimits\BackgroundJobsServiceWithOneSecondTurnLimit;
use DDD\Tests\Agents\Fixtures\ToolLimits\DispatchServiceWithOneSecondLimit;
use DDD\Tests\Agents\Fixtures\ToolLimits\ExecutionServiceWithASwallowingTool;
use DDD\Tests\Agents\Fixtures\ToolLimits\TargetLoopSwallowingTheAbort;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The time limit of a tool call really stops it: a body that swallows the abort of one target (a catch-all around each
 * step of a loop) is hit again at its next step instead of running on without any limit, and a result it returns after
 * the abort becomes the timeout failure — on the turn's inline path and on the in-turn path of a background tool call —
 * so the call row gets a FAILED final state with what the body reported, never a COMPLETED that hides the abort.
 */
class AgentToolExecutionAlarmTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!AgentToolExecutionAlarm::isSupported()) {
            self::markTestSkipped('pcntl is not available');
        }
    }

    public function testABodyThatSwallowsTheAbortIsHitAgainAtEveryStepAndEndsWithinSeconds(): void
    {
        $targetLoopSwallowingTheAbort = new TargetLoopSwallowingTheAbort();
        $agentToolExecutionAlarm = new AgentToolExecutionAlarm();
        $startedAt = microtime(true);
        $agentToolExecutionAlarm->arm('copyFiles', 1);
        try {
            $targetLoopSwallowingTheAbort->copyTargets(4, 3.0);
        } finally {
            $agentToolExecutionAlarm->disarm();
        }
        $elapsedSeconds = microtime(true) - $startedAt;

        // without the repetition: 1 s, then three targets of 3 s each without any limit (10 s)
        self::assertLessThan(6.0, $elapsedSeconds);
        self::assertTrue($agentToolExecutionAlarm->hasFired());
        self::assertCount(4, $targetLoopSwallowingTheAbort->targetLines);
        foreach ($targetLoopSwallowingTheAbort->targetLines as $targetLine) {
            self::assertStringContainsString("failed: tool 'copyFiles' exceeded the 1s execution timeout", $targetLine);
        }
    }

    public function testTheRepetitionStopsOnceTheBodyEndedAndTheHandlerBeforeIsBack(): void
    {
        $handlerBefore = pcntl_signal_get_handler(SIGALRM);
        $agentToolExecutionAlarm = new AgentToolExecutionAlarm();
        $agentToolExecutionAlarm->arm('readDocuments', 1);
        try {
            try {
                $endsAt = microtime(true) + 3;
                while (microtime(true) < $endsAt) {
                    usleep(10_000);
                }
                self::fail('the limit throws');
            } catch (AgentToolExecutionTimeoutException) {
                AgentToolExecutionAlarm::stopRepeatingAfterTheBodyEnded();
            }
            // the platform's work after the body is never hit again
            $endsAt = microtime(true) + 1.5;
            while (microtime(true) < $endsAt) {
                usleep(10_000);
            }
        } finally {
            $agentToolExecutionAlarm->disarm();
        }
        self::assertSame($handlerBefore, pcntl_signal_get_handler(SIGALRM));
        self::assertNull(AgentToolExecutionAlarm::findGuardingAlarm());
    }

    public function testTheInlinePathTurnsAResultAfterTheAbortIntoTheTimeoutFailureWithWhatTheBodyReported(): void
    {
        $dispatchService = new DispatchServiceWithOneSecondLimit(new ExecutionServiceWithASwallowingTool(new TargetLoopSwallowingTheAbort(), 2, 3.0));
        $toolCall = new ToolCall();
        $toolCall->name = 'copyFiles';

        try {
            $dispatchService->runExecution($toolCall, AIConversation::newInstance());
            self::fail('a result after the abort is the timeout failure');
        } catch (AgentToolExecutionTimeoutException $timeout) {
            self::assertStringStartsWith("tool 'copyFiles' exceeded the 1s execution timeout and was aborted; it went on for a moment after the abort", $timeout->getMessage());
            self::assertStringContainsString('What it reported before it stopped: target 1 failed:', $timeout->getMessage());
        }
    }

    public function testTheInTurnPathOfABackgroundToolCallDoesTheSame(): void
    {
        $toolCallBackgroundJobsService = new BackgroundJobsServiceWithOneSecondTurnLimit(new ExecutionServiceWithASwallowingTool(new TargetLoopSwallowingTheAbort(), 2, 3.0));
        $toolCall = new ToolCall();
        $toolCall->name = 'readDocuments';

        $this->expectException(AgentToolExecutionTimeoutException::class);
        $this->expectExceptionMessage('it went on for a moment after the abort');
        $toolCallBackgroundJobsService->runFallback($toolCall);
    }
}
