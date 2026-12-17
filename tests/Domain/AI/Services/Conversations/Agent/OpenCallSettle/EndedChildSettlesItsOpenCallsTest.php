<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\OpenCallSettle;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use PHPUnit\Framework\TestCase;

/**
 * A delegation child that ends without its verdict leaves no call open: its PENDING and RUNNING tool-call rows are
 * written FAILED with a reason; settled rows stay as they are.
 */
class EndedChildSettlesItsOpenCallsTest extends TestCase
{
    public function testAFailedChildLeavesNoQueuedOrRunningRow(): void
    {
        $childConversation = new AIConversation();
        $childConversation->messages = AIConversationMessages::newInstance();
        $queuedCall = $this->appendToolCallRow($childConversation, AIConversationMessage::STATUS_PENDING, null);
        $runningCall = $this->appendToolCallRow($childConversation, AIConversationMessage::STATUS_RUNNING, 'cURL error 28: timed out');
        $completedCall = $this->appendToolCallRow($childConversation, AIConversationMessage::STATUS_COMPLETED, '# Page');
        $agentService = new OpenCallSettleAgentServiceDouble();

        $agentService->settleOpenToolCallRowsOfEndedChildForTest(new AgentRun(), $childConversation);

        self::assertSame(AIConversationMessage::STATUS_FAILED, $queuedCall->toolCall->status);
        self::assertSame(AIConversationAgentService::CALL_ENDED_WITH_ITS_SUB_AGENT_RESULT, $queuedCall->toolCall->result);
        self::assertSame(AIConversationMessage::STATUS_FAILED, $runningCall->toolCall->status);
        self::assertSame('cURL error 28: timed out', $runningCall->toolCall->result, 'a result already there stays');
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $completedCall->toolCall->status);
        self::assertSame([$queuedCall, $runningCall], $agentService->inMemoryMessagesService->persistedMessages, 'only the open rows are written');
    }

    protected function appendToolCallRow(AIConversation $conversation, string $status, ?string $result): AIConversationMessage
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_' . $status;
        $toolCall->name = 'getWebPageAsMarkdown';
        $toolCall->arguments = ['url' => 'https://example.com/'];
        $toolCall->status = $status;
        $toolCall->result = $result;
        $message = new AIConversationMessage();
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->indexInConversation = $conversation->messages->count();
        $message->toolCall = $toolCall;
        $conversation->messages->add($message);
        return $message;
    }
}
