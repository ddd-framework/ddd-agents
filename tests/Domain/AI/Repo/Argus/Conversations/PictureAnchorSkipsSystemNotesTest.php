<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentMessagesRequestComposer;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;

/**
 * The picture anchor never lands on a system or developer note the harness wrote between the results: it marks the
 * newest tool result or owner message with text before the oldest picture result.
 */
class PictureAnchorSkipsSystemNotesTest extends UnitTestCase
{
    /** @return array<int, array<string, mixed>> owner message, step, tool result, two system notes, picture result */
    protected static function buildWireMessages(): array
    {
        return [
            ['role' => 'user', 'content' => 'measure the page'],
            ['role' => 'assistant', 'content' => [['type' => 'tool_use', 'id' => 'call_a', 'name' => 'readPage', 'input' => []]]],
            ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 'call_a', 'content' => 'page read'], ['type' => 'text', 'text' => 'result of readPage']]],
            ['role' => 'system', 'content' => [['type' => 'text', 'text' => 'Tools added now', 'prompt_cache_breakpoint' => ArgusAIAgentConversation::PROMPT_CACHE_BREAKPOINT]]],
            ['role' => 'system', 'content' => [['type' => 'text', 'text' => '[SIGNAL:plan] old plan note']]],
            ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 'call_b', 'content' => 'picture'], ['type' => 'text', 'text' => 'result of viewImages']]],
        ];
    }

    protected function anchorBefore(int $endPosition, ?array &$wireMessages = null): array
    {
        $wireMessages ??= static::buildWireMessages();
        /** @var ArgusAIAgentConversation $argusAIAgentConversation */
        $argusAIAgentConversation = (new ReflectionClass(ArgusAIAgentConversation::class))->newInstanceWithoutConstructor();
        $argusAIAgentConversation->addPromptCacheBreakpointToLastConversationTextMessageBefore($wireMessages, $endPosition, false);
        return $wireMessages;
    }

    public function testTheAnchorSkipsTheSystemNotesAndMarksTheToolResultBeforeThem(): void
    {
        $wireMessages = $this->anchorBefore(5);
        self::assertArrayHasKey('prompt_cache_breakpoint', $wireMessages[2]['content'][1], 'the tool result before the notes carries the anchor');
        self::assertArrayNotHasKey('prompt_cache_breakpoint', $wireMessages[4]['content'][0], 'the old system note carries no marker');
        self::assertSame(static::buildWireMessages()[3], $wireMessages[3], 'the marked system note is left as it was');
    }

    /**
     * The notes as the loop builds them for the Messages API: the owner's role and the flag the composer turns into a
     * system message, one of them cleared by the provider at the next owner message.
     */
    public function testTheAnchorSkipsNotesTheLoopBuildsWithTheOwnersRole(): void
    {
        $wireMessages = static::buildWireMessages();
        $wireMessages[3] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Tools added now', 'prompt_cache_breakpoint' => ArgusAIAgentConversation::PROMPT_CACHE_BREAKPOINT]], AgentMessagesRequestComposer::KEY_AS_SYSTEM_MESSAGE => true];
        $wireMessages[4] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => '[SIGNAL:plan] old plan note']], AgentMessagesRequestComposer::KEY_AS_SYSTEM_MESSAGE => true, AgentMessagesRequestComposer::KEY_CLEAR_AT => 'next_user_message'];
        $wireMessages = $this->anchorBefore(5, $wireMessages);
        self::assertArrayHasKey('prompt_cache_breakpoint', $wireMessages[2]['content'][1], 'the tool result before the notes carries the anchor');
        self::assertArrayNotHasKey('prompt_cache_breakpoint', $wireMessages[4]['content'][0], 'the note with clear_at carries no marker');
    }

    public function testTheGeneralRuleStillMarksTheNewestTextMessage(): void
    {
        $wireMessages = static::buildWireMessages();
        /** @var ArgusAIAgentConversation $argusAIAgentConversation */
        $argusAIAgentConversation = (new ReflectionClass(ArgusAIAgentConversation::class))->newInstanceWithoutConstructor();
        $argusAIAgentConversation->addPromptCacheBreakpointToLastTextMessageBefore($wireMessages, 5, false);
        self::assertArrayHasKey('prompt_cache_breakpoint', $wireMessages[4]['content'][0], 'the other markers keep their rule');
    }

    /**
     * Every marker rule skips a note the provider clears: Anthropic refuses cache_control on a turn-scoped system
     * message. This is the rule of the marker before a picture retired at a turn change, which runs with the picture
     * anchor on or off.
     */
    public function testNoMarkerOfAnyRuleLandsOnANoteWithClearAt(): void
    {
        $wireMessages = static::buildWireMessages();
        $wireMessages[4] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => '[SIGNAL:plan] old plan note']], AgentMessagesRequestComposer::KEY_AS_SYSTEM_MESSAGE => true, AgentMessagesRequestComposer::KEY_CLEAR_AT => 'next_user_message'];
        /** @var ArgusAIAgentConversation $argusAIAgentConversation */
        $argusAIAgentConversation = (new ReflectionClass(ArgusAIAgentConversation::class))->newInstanceWithoutConstructor();
        $argusAIAgentConversation->addPromptCacheBreakpointToLastTextMessageBefore($wireMessages, 5, false);
        self::assertArrayNotHasKey('prompt_cache_breakpoint', $wireMessages[4]['content'][0]);
        self::assertSame(static::buildWireMessages()[3], $wireMessages[3], 'the marker falls back to the note before it, which carries one already');
    }

    /** The conversion to cache_control drops a marker that sits on a note with clear_at anyway (safety net) */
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
        self::assertArrayNotHasKey('prompt_cache_breakpoint', $convertedMessages[1]['content'][0]);
    }
}
