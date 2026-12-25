<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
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

    public function testTheGeneralRuleStillMarksTheNewestTextMessage(): void
    {
        $wireMessages = static::buildWireMessages();
        /** @var ArgusAIAgentConversation $argusAIAgentConversation */
        $argusAIAgentConversation = (new ReflectionClass(ArgusAIAgentConversation::class))->newInstanceWithoutConstructor();
        $argusAIAgentConversation->addPromptCacheBreakpointToLastTextMessageBefore($wireMessages, 5, false);
        self::assertArrayHasKey('prompt_cache_breakpoint', $wireMessages[4]['content'][0], 'the other markers keep their rule');
    }
}
