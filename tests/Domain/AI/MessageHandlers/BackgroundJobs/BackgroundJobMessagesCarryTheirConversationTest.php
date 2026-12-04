<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\MessageHandlers\BackgroundJobs;

use DDD\Domain\AI\Interfaces\AIConversationOverheadCostsMessageInterface;
use DDD\Domain\AI\MessageHandlers\BackgroundJobs\AgentBackgroundJobCheckMessage;
use DDD\Domain\AI\MessageHandlers\BackgroundJobs\AgentToolCallBackgroundJobMessage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The messages of the background workers name their conversation for the host's overhead-cost middleware:
 * a model call the body of a `tool.call` job makes, and the screening of an end's outcome in a check, are filed under
 * the conversation, as in the turn. A message serialized before the field existed attributes nothing.
 */
class BackgroundJobMessagesCarryTheirConversationTest extends UnitTestCase
{
    public function testBothMessagesNameTheirConversation(): void
    {
        $toolCallMessage = new AgentToolCallBackgroundJobMessage(149, 33108);
        $checkMessage = new AgentBackgroundJobCheckMessage(150, '2026-12-04 12:00:00', 33108);

        self::assertInstanceOf(AIConversationOverheadCostsMessageInterface::class, $toolCallMessage);
        self::assertInstanceOf(AIConversationOverheadCostsMessageInterface::class, $checkMessage);
        self::assertSame(33108, $toolCallMessage->getAIConversationIdForOverheadCosts());
        self::assertSame(33108, $checkMessage->getAIConversationIdForOverheadCosts());
        self::assertNull((new AgentToolCallBackgroundJobMessage(149))->getAIConversationIdForOverheadCosts());
    }
}
