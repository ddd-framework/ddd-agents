<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultRecordingEntry;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolCallRefusedTemporarilyException;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Tests\Agents\Presentation\Services\Probes\StubbedResponseToolExecutor;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A TEMPORARY refusal — nothing ran, the same call can run later (a limit of running work, a busy resource) — reaches
 * the agent loop as such: a tool throws {@see AgentToolCallRefusedTemporarilyException} (or answers
 * {@see MCPToolResponse::temporaryRefusal()}), the executor answers its text WITHOUT the failure prefix, the tool result
 * and the call carry the flag, and a stored call holds the key only when it is true.
 */
class MCPToolExecutorTemporaryRefusalTest extends UnitTestCase
{
    protected const string REFUSAL_TEXT = 'Two commands already run in the background (#215, #216): wait for one or stop one before another long command. Nothing was run.';

    public function testAThrownTemporaryRefusalIsAnsweredWithoutTheFailurePrefix(): void
    {
        $response = (new StubbedResponseToolExecutor())->callAnswerFailedToolCall(new AgentToolCallRefusedTemporarilyException(self::REFUSAL_TEXT), 'shell');

        self::assertNotNull($response);
        self::assertTrue($response->isError);
        self::assertTrue($response->isTemporaryRefusal());
        self::assertFalse($response->isFinalRefusal());
        self::assertNull($response->refusalKind, 'no gate refusal: the repeat guards do not read it');
        self::assertSame(self::REFUSAL_TEXT, $response->content[0]['text']);
    }

    public function testAnyOtherRefusalOfTheToolKeepsTheFailurePrefix(): void
    {
        $response = (new StubbedResponseToolExecutor())->callAnswerFailedToolCall(new BadRequestException('Nothing run: command is missing.'), 'shell');

        self::assertNotNull($response);
        self::assertFalse($response->isTemporaryRefusal());
        self::assertStringStartsWith("Execution failed for Tool 'shell': ", $response->content[0]['text']);
    }

    public function testTheToolResultAndTheCallCarryTheTemporaryRefusal(): void
    {
        $executor = new StubbedResponseToolExecutor();
        $executor->stubbedResponse = MCPToolResponse::temporaryRefusal(self::REFUSAL_TEXT);

        $toolResult = $executor->callExecuteTool('shell', ['command' => 'sleep 120 && echo c', 'background' => true]);
        self::assertTrue($toolResult->isError);
        self::assertTrue($toolResult->refusalIsTemporary);
        self::assertFalse($toolResult->refusalIsFinal);
        self::assertStringContainsString(self::REFUSAL_TEXT, $toolResult->content);
        self::assertStringNotContainsString('Execution failed', $toolResult->content);
        self::assertStringNotContainsString('refusalIsTemporary', $toolResult->content, 'the model reads the refusal text, not the flag');

        $toolCall = $this->toolCall();
        $toolCall->applyExecutionOutcome($toolResult);
        self::assertTrue($toolCall->isRefusedTemporarily());
        self::assertFalse($toolCall->wasRefusedByGate);
        $storedStructure = json_decode((string)$toolCall->toJSON(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($storedStructure['wasRefusedTemporarily']);

        $adoptingToolCall = $this->toolCall();
        $adoptingToolCall->adoptOutcomeOf($toolCall);
        self::assertTrue($adoptingToolCall->isRefusedTemporarily(), 'a forked child or a job worker hands the flag over');
    }

    public function testACallThatWasNotRefusedTemporarilyIsStoredWithoutTheKey(): void
    {
        $toolCall = $this->toolCall();
        $toolCall->applyExecutionOutcome(new ToolResult('done'));
        self::assertNull($toolCall->wasRefusedTemporarily, 'never false');
        self::assertArrayNotHasKey('wasRefusedTemporarily', json_decode((string)$toolCall->toJSON(), true, 512, JSON_THROW_ON_ERROR));

        $plainError = new ToolResult('Tool error: timeout.', true);
        $toolCall->applyExecutionOutcome($plainError);
        self::assertFalse($toolCall->isRefusedTemporarily());
    }

    public function testARecordedRunKeepsTheFlag(): void
    {
        $toolResult = new ToolResult(self::REFUSAL_TEXT, true);
        $toolResult->refusalIsTemporary = true;
        $storedEntry = ToolResultRecordingEntry::forToolResult('shell', '{}', $toolResult)->toStoredEntry();
        self::assertTrue($storedEntry['refusalIsTemporary']);
        self::assertTrue(ToolResultRecordingEntry::fromStoredEntry($storedEntry)->buildToolResult()->refusalIsTemporary);

        $storedWithoutTheFlag = ToolResultRecordingEntry::forToolResult('shell', '{}', new ToolResult('done'))->toStoredEntry();
        self::assertArrayNotHasKey('refusalIsTemporary', $storedWithoutTheFlag);
        self::assertFalse(ToolResultRecordingEntry::fromStoredEntry($storedWithoutTheFlag)->buildToolResult()->refusalIsTemporary);
    }

    protected function toolCall(): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_1';
        $toolCall->name = 'shell';
        $toolCall->arguments = ['command' => 'sleep 120 && echo c', 'background' => true];
        return $toolCall;
    }
}
