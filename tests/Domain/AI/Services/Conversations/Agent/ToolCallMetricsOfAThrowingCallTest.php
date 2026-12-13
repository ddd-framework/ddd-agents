<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Tests\Agents\Support\UnitTestCase;
use RuntimeException;

/**
 * A call whose tool throws (a timeout) keeps the metrics it reported before the throw: the dispatch stores the row
 * FAILED with them, and those are the calls a claim or timing metric explains
 */
class ToolCallMetricsOfAThrowingCallTest extends UnitTestCase
{
    public function testTheMetricsReportedBeforeTheThrowStayOnTheCall(): void
    {
        $conversation = new AIConversation();
        $conversation->id = 4711;
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_throws';
        $toolCall->name = 'demoTool';

        $thrownMessage = null;
        try {
            (new MetricsThenThrowingExecutionService())->runPassedToolCall($toolCall, $conversation);
        } catch (RuntimeException $runtimeException) {
            $thrownMessage = $runtimeException->getMessage();
        }

        self::assertSame('timeout while the tool ran', $thrownMessage, 'the tool\'s exception propagates');

        self::assertSame(640, $toolCall->metrics?->findValueOfMetric('demo.claimMs'));
        self::assertNotNull($toolCall->durationSeconds);
    }
}
