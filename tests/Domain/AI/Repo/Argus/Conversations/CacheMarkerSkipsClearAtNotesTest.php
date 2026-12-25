<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentMessagesRequestComposer;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;

/**
 * No cache marker lands on a note the provider clears (clear_at): Anthropic refuses cache_control on a turn-scoped
 * system message. The rule of the marker before a picture retired at a turn change uses the general marker method.
 */
class CacheMarkerSkipsClearAtNotesTest extends UnitTestCase
{
    public function testTheMarkerSkipsANoteWithClearAt(): void
    {
        $wireMessages = [
            ['role' => 'user', 'content' => 'measure the page'],
            ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'result of viewImages']]],
            ['role' => 'user', 'content' => [['type' => 'text', 'text' => '[SIGNAL:plan] old plan note']], AgentMessagesRequestComposer::KEY_AS_SYSTEM_MESSAGE => true, AgentMessagesRequestComposer::KEY_CLEAR_AT => 'next_user_message'],
            ['role' => 'user', 'content' => 'next turn'],
        ];
        /** @var ArgusAIAgentConversation $argusAIAgentConversation */
        $argusAIAgentConversation = (new ReflectionClass(ArgusAIAgentConversation::class))->newInstanceWithoutConstructor();
        $argusAIAgentConversation->addPromptCacheBreakpointToLastTextMessageBefore($wireMessages, 3, false);
        self::assertArrayNotHasKey('prompt_cache_breakpoint', $wireMessages[2]['content'][0]);
        self::assertArrayHasKey('prompt_cache_breakpoint', $wireMessages[1]['content'][0]);
    }

    public function testTheCacheControlConversionNeverMarksANoteWithClearAt(): void
    {
        $wireMessages = [
            ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'measure', 'prompt_cache_breakpoint' => ArgusAIAgentConversation::PROMPT_CACHE_BREAKPOINT]]],
            ['role' => 'user', 'content' => [['type' => 'text', 'text' => '[SIGNAL:plan]', 'prompt_cache_breakpoint' => ArgusAIAgentConversation::PROMPT_CACHE_BREAKPOINT]], AgentMessagesRequestComposer::KEY_AS_SYSTEM_MESSAGE => true, AgentMessagesRequestComposer::KEY_CLEAR_AT => 'next_user_message'],
        ];
        /** @var ArgusAIAgentConversation $argusAIAgentConversation */
        $argusAIAgentConversation = (new ReflectionClass(ArgusAIAgentConversation::class))->newInstanceWithoutConstructor();
        $convertedMessages = $argusAIAgentConversation->convertPromptCacheBreakpointsToAnthropicCacheControl($wireMessages);
        self::assertArrayHasKey('cache_control', $convertedMessages[0]['content'][0]);
        self::assertArrayNotHasKey('cache_control', $convertedMessages[1]['content'][0]);
    }
}
