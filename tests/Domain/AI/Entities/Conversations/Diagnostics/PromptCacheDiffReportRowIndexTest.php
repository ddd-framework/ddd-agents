<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Diagnostics;

use DDD\Domain\AI\Entities\Conversations\Diagnostics\PromptCacheDiffReport;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The cache diff names the conversation row the first differing part of a wire message renders: on the Messages API
 * one message holds the blocks of many rows, so the wire position alone does not say which row changed.
 */
class PromptCacheDiffReportRowIndexTest extends UnitTestCase
{
    public function testTheFirstDifferingToolResultBlockNamesItsCallRow(): void
    {
        $previousMessage = ['role' => 'user', 'content' => [
            ['type' => 'tool_result', 'tool_use_id' => 'toolu_a', 'content' => 'ok'],
            ['type' => 'tool_result', 'tool_use_id' => 'toolu_b', 'content' => 'failed'],
        ]];
        $currentMessage = ['role' => 'user', 'content' => [
            ['type' => 'tool_result', 'tool_use_id' => 'toolu_a', 'content' => 'ok'],
            ['type' => 'tool_result', 'tool_use_id' => 'toolu_b', 'content' => 'failed (shortened)'],
        ]];

        self::assertSame(8, PromptCacheDiffReport::findRowIndexOfDifference($previousMessage, $currentMessage, $this->buildRows()));
    }

    public function testAnInsertedSignalNamesItsRow(): void
    {
        $previousMessage = ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'the note']]];
        $currentMessage = ['role' => 'user', 'content' => [['type' => 'text', 'text' => '[SIGNAL:SUB_AGENT_RUN_ENDED] Set ended']]];

        self::assertSame(9, PromptCacheDiffReport::findRowIndexOfDifference($previousMessage, $currentMessage, $this->buildRows()));
    }

    public function testAMessageWithoutARowNamesNone(): void
    {
        self::assertNull(PromptCacheDiffReport::findRowIndexOfDifference(null, ['role' => 'user', 'content' => 'hello'], $this->buildRows()));
    }

    protected function buildRows(): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        foreach ([7 => 'toolu_a', 8 => 'toolu_b'] as $messageIndex => $toolCallId) {
            $message = new AIConversationMessage();
            $message->indexInConversation = $messageIndex;
            $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
            $toolCall = new ToolCall();
            $toolCall->toolCallId = $toolCallId;
            $message->toolCall = $toolCall;
            $messages->add($message);
        }
        $signal = new AIConversationMessage();
        $signal->indexInConversation = 9;
        $signal->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $signal->signalSource = AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED;
        $signal->message = 'Set ended';
        $messages->add($signal);
        return $messages;
    }
}
