<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The detach window of one model step ({@see AgentBackgroundJobsService::computeDetachWindowSecondsOfStep()}): the
 * calls of a step share one window, a later call waits only what the calls before it left over, at least the short
 * floor. With a window per call, `readDocuments` and `shell` in one step added up to more than a minute.
 */
class DetachWindowOfAStepTest extends UnitTestCase
{
    public function testTheFirstCallOfAStepGetsTheWholeWindow(): void
    {
        [$messages, $calls] = $this->step(['call_a' => null, 'call_b' => null]);

        self::assertSame(30, AgentBackgroundJobsService::computeDetachWindowSecondsOfStep(30, $messages, $calls['call_a'], 'call_a'));
    }

    public function testALaterCallGetsWhatTheCallsBeforeItLeftOver(): void
    {
        [$messages, $calls] = $this->step(['call_a' => 12.4, 'call_b' => 0.6, 'call_c' => null]);

        self::assertSame(17, AgentBackgroundJobsService::computeDetachWindowSecondsOfStep(30, $messages, $calls['call_c'], 'call_c'));
    }

    public function testACallAfterAnUsedUpWindowKeepsTheShortFloor(): void
    {
        [$messages, $calls] = $this->step(['call_a' => 30.1, 'call_b' => null]);

        self::assertSame(AgentBackgroundJobsService::MIN_DETACH_WINDOW_SECONDS_OF_A_LATER_CALL, AgentBackgroundJobsService::computeDetachWindowSecondsOfStep(30, $messages, $calls['call_b'], 'call_b'));
        self::assertSame(2, AgentBackgroundJobsService::computeDetachWindowSecondsOfStep(2, $messages, $calls['call_b'], 'call_b'), 'never above the configured window');
    }

    public function testASingleCallOrACallWithoutRowsGetsTheWholeWindow(): void
    {
        $singleCall = new ToolCall();
        $singleCall->toolCallId = 'call_single';
        self::assertSame(30, AgentBackgroundJobsService::computeDetachWindowSecondsOfStep(30, new AIConversationMessages(), $singleCall, 'call_single'));
        [, $calls] = $this->step(['call_a' => 25.0, 'call_b' => null]);
        self::assertSame(30, AgentBackgroundJobsService::computeDetachWindowSecondsOfStep(30, null, $calls['call_b'], 'call_b'));
        self::assertSame(30, AgentBackgroundJobsService::computeDetachWindowSecondsOfStep(30, null, null, null));
    }

    public function testCallsOfAnotherStepDoNotCount(): void
    {
        [$messages, $calls] = $this->step(['call_a' => null]);
        $earlierStepCall = new ToolCall();
        $earlierStepCall->toolCallId = 'call_old';
        $earlierStepCall->emittedBatchId = 'call_old';
        $earlierStepCall->durationSeconds = 29.0;
        $earlierRow = $this->row($earlierStepCall);
        $messages->add($earlierRow);

        self::assertSame(30, AgentBackgroundJobsService::computeDetachWindowSecondsOfStep(30, $messages, $calls['call_a'], 'call_a'));
    }

    /**
     * One step's call rows (batch id = the first call's id), each with its run time once it ran (null: not yet run).
     *
     * @param array<string, float|null> $durationsByToolCallId
     * @return array{0: AIConversationMessages, 1: array<string, ToolCall>}
     */
    protected function step(array $durationsByToolCallId): array
    {
        $messages = new AIConversationMessages();
        $calls = [];
        $batchId = (string)array_key_first($durationsByToolCallId);
        foreach ($durationsByToolCallId as $toolCallId => $durationSeconds) {
            $toolCall = new ToolCall();
            $toolCall->toolCallId = $toolCallId;
            $toolCall->emittedBatchId = $batchId;
            $toolCall->emittedBatchSize = count($durationsByToolCallId);
            $toolCall->durationSeconds = $durationSeconds;
            $row = $this->row($toolCall);
            $messages->add($row);
            $calls[$toolCallId] = $toolCall;
        }
        return [$messages, $calls];
    }

    protected function row(ToolCall $toolCall): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->toolCall = $toolCall;
        return $message;
    }
}
