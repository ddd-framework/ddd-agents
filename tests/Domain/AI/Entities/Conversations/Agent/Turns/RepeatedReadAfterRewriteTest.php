<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Turns;

use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentRepeatedToolCallCheck;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationToolCallHistory;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The repeat guard and a render → look → fix loop on fixed names: a look at check pictures that a shell step rewrote
 * since the last identical look reads new content and is never counted as a repeat; identical looks without a change
 * between them still are.
 */
class RepeatedReadAfterRewriteTest extends UnitTestCase
{
    protected int $nextIndex = 1;

    public function testALookAfterEveryRewriteIsNeverARepeat(): void
    {
        $rows = [];
        for ($round = 1; $round <= 5; $round++) {
            $rows[] = $this->callRow('runShellCommand', ['command' => 'pdftoppm -png -r 60 out/cards.pdf work/c/chk'], MCPToolEffect::WORKSPACE);
            $rows[] = $this->callRow('viewWorkspaceImages', ['paths' => ['work/c/chk-1.png', 'work/c/chk-2.png']], MCPToolEffect::READ);
            self::assertSame(1, AIConversationToolCallHistory::fromRows($rows)->countCallsWithSignatureSinceLastChange(end($rows)->toolCall), 'round ' . $round);
        }
        self::assertSame(5, AIConversationToolCallHistory::fromRows($rows)->countCallsWithSignature(end($rows)->toolCall->signature()), 'the plain count still sees every look');
    }

    public function testIdenticalLooksWithoutAChangeStillCount(): void
    {
        $rows = [$this->callRow('runShellCommand', ['command' => 'pdftoppm -png out/cards.pdf work/c/chk'], MCPToolEffect::WORKSPACE)];
        for ($look = 1; $look <= AgentRepeatedToolCallCheck::MAX_REPEATED_TOOL_CALLS; $look++) {
            $rows[] = $this->callRow('viewWorkspaceImages', ['paths' => ['work/c/chk-1.png']], MCPToolEffect::READ);
            // a look at another picture changes nothing
            $rows[] = $this->callRow('viewWorkspaceImages', ['paths' => ['work/c/other.png']], MCPToolEffect::READ);
        }
        $history = AIConversationToolCallHistory::fromRows($rows);
        self::assertSame(AgentRepeatedToolCallCheck::MAX_REPEATED_TOOL_CALLS, $history->countCallsWithSignatureSinceLastChange($rows[1]->toolCall));
    }

    public function testAnIdenticalShellStepCountsAsBefore(): void
    {
        $rows = [];
        for ($run = 1; $run <= 3; $run++) {
            $rows[] = $this->callRow('runShellCommand', ['command' => 'make'], MCPToolEffect::WORKSPACE);
            $rows[] = $this->callRow('writeWorkspaceFile', ['path' => 'work/c/x.txt', 'content' => (string)$run], MCPToolEffect::WORKSPACE);
        }
        self::assertSame(3, AIConversationToolCallHistory::fromRows($rows)->countCallsWithSignatureSinceLastChange($rows[0]->toolCall));
    }

    /** @param array<string, mixed> $arguments */
    protected function callRow(string $toolName, array $arguments, string $effect): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->indexInConversation = $this->nextIndex++;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->message = '';
        $toolCall = new ToolCall();
        $toolCall->name = $toolName;
        $toolCall->arguments = $arguments;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->result = 'done';
        $toolCall->stampEffect(new MCPToolEffect($effect));
        $message->toolCall = $toolCall;
        return $message;
    }
}
