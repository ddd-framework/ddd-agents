<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Evals\AgentEvalToolResultExtraction;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeSavedRecordMarkdownResponseDto;
use DDD\Tests\Agents\Presentation\Services\Probes\ResultRenderingToolExecutor;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A result the model reads as markdown stores only the loop-control fields as `structuredContent`; an evaluation
 * fixture that reads its id by `path` (an undo's `argsFromResult`, `argsFromToolResult`) never resolved. The ids of
 * the result are now stored beside it (`resultIdentifiers`) and the path reads them; the model's wire never shows them.
 */
class MarkdownResultKeepsItsIdsAddressableTest extends UnitTestCase
{
    public function testThePathOfAnIdResolvesOnAMarkdownRenderedResult(): void
    {
        $response = (new ResultRenderingToolExecutor())->callRenderToolResultForModel(new ProbeSavedRecordMarkdownResponseDto(), 'saveOrder', false);
        $storedResult = (string)json_encode($response);

        self::assertSame(['entityId' => 41, 'relatedIds' => [7, 8]], $response->resultIdentifiers, 'ids only, no other field');
        self::assertSame(41, AgentEvalToolResultExtraction::fromExtractionBlock(['path' => 'entityId'], 'orderId')->resolveValueFromToolResult($storedResult));
        self::assertNull(AgentEvalToolResultExtraction::fromExtractionBlock(['path' => 'title'])->resolveValueFromToolResult($storedResult));
    }

    public function testTheIdsNeverReachTheModel(): void
    {
        $response = (new ResultRenderingToolExecutor())->callRenderToolResultForModel(new ProbeSavedRecordMarkdownResponseDto(), 'saveOrder', false);
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_1';
        $toolCall->result = (string)json_encode($response);

        self::assertStringNotContainsString('resultIdentifiers', (string)json_encode($toolCall->toOpenAiToolResultArray()));
    }
}
