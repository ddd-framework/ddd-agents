<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\PromptCache;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Infrastructure\Libs\Config;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationModelCallsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/** A turn waiting for its sub-agents keeps its Anthropic cache for one hour; every other call keeps the default. */
class OneHourCacheForWaitingTurnsTest extends UnitTestCase
{
    public function testTheMarkersCarryTheOneHourLifetimeOnlyWhenAsked(): void
    {
        $argusAIAgentConversation = self::instantiateWithoutConstructor(ArgusAIAgentConversation::class);
        $argusAIAgentConversation->anthropicPromptCacheWriteTtl = null;
        self::assertSame(['type' => 'ephemeral'], $argusAIAgentConversation->buildAnthropicCacheControl());

        $argusAIAgentConversation->anthropicPromptCacheWriteTtl = AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR;
        self::assertSame(['type' => 'ephemeral', 'ttl' => '1h'], $argusAIAgentConversation->buildAnthropicCacheControl());
        $wireMessages = $argusAIAgentConversation->convertPromptCacheBreakpointsToAnthropicCacheControl([
            ['role' => 'system', 'content' => [['type' => 'text', 'text' => 'base', 'prompt_cache_breakpoint' => true]]],
        ]);
        self::assertSame(['type' => 'ephemeral', 'ttl' => '1h'], $wireMessages[0]['content'][0]['cache_control']);
    }

    public function testTheSettingSwitchesItOff(): void
    {
        Config::overrideSettingForTest(AIConversationModelCallsService::ONE_HOUR_PROMPT_CACHE_FOR_WAITING_TURNS_SETTING, false);
        try {
            $conversation = new \DDD\Domain\AI\Entities\Conversations\AIConversation();
            self::assertNull(AIConversationModelCallsService::findAnthropicPromptCacheWriteTtlOfCall($conversation));
        } finally {
            Config::resetSettingOverridesForTest();
        }
    }
}
