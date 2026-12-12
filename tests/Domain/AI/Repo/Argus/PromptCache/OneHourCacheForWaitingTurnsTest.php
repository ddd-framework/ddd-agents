<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\PromptCache;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateTool;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Infrastructure\Libs\Config;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationModelCallsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A turn writes ONE Anthropic cache lifetime from its first call to its last: the first call decides (one hour when it
 * offers `delegate`, whose runs outlast the 5-minute default) and records it, every later call of the turn reads it. A
 * lifetime switched mid-turn — the earlier rule turned one hour on at the first call after a delegation wave started —
 * read nothing the calls before it had written.
 */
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
            $conversation = $this->conversation($this->ownerText(0));
            self::assertNull(AIConversationModelCallsService::findAnthropicPromptCacheWriteTtlOfCall($conversation, [DelegateTool::NAME]));
        } finally {
            Config::resetSettingOverridesForTest();
        }
    }

    public function testTheFirstCallOfATurnDecidesFromTheOfferedTools(): void
    {
        $conversation = $this->conversation($this->ownerText(0));
        self::assertSame(
            AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR,
            AIConversationModelCallsService::findAnthropicPromptCacheWriteTtlOfCall($conversation, ['readFile', DelegateTool::NAME]),
            'a turn that can start runs and wait for them writes one hour from its first call'
        );
        self::assertNull(
            AIConversationModelCallsService::findAnthropicPromptCacheWriteTtlOfCall($conversation, ['readFile']),
            'a turn that cannot delegate keeps the default'
        );
    }

    /**
     * The measured case: a turn whose first calls wrote the default lifetime starts a delegation wave. The call after
     * the wave keeps the default (one hour there read 0 of the 80k written before it).
     */
    public function testAWaveStartedMidTurnNeverSwitchesTheLifetime(): void
    {
        $conversation = $this->conversation(
            $this->ownerText(0),
            $this->callOfTurn(1, AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT, 'listFiles'),
            $this->callOfTurn(2, AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT, DelegateTool::NAME)
        );
        self::assertSame(1, $conversation->messages->buildCurrentTurn()->countSubAgentsStarted(), 'the wave started');
        self::assertNull(AIConversationModelCallsService::findAnthropicPromptCacheWriteTtlOfCall($conversation, [DelegateTool::NAME]));
    }

    public function testATurnThatStartedOnOneHourKeepsItAfterTheToolsChanged(): void
    {
        $conversation = $this->conversation(
            $this->ownerText(0),
            $this->callOfTurn(1, AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR, 'readFile'),
            $this->continuationSignal(2)
        );
        self::assertSame(
            AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR,
            AIConversationModelCallsService::findAnthropicPromptCacheWriteTtlOfCall($conversation, ['readFile']),
            'a chunk of the same turn reads the recorded lifetime'
        );
    }

    public function testANewTurnDecidesAgain(): void
    {
        $conversation = $this->conversation(
            $this->ownerText(0),
            $this->callOfTurn(1, AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR, DelegateTool::NAME),
            $this->ownerText(2)
        );
        self::assertNull(AIConversationModelCallsService::findPromptCacheWriteTtlRecordedInCurrentTurn($conversation));
        self::assertNull(AIConversationModelCallsService::findAnthropicPromptCacheWriteTtlOfCall($conversation, ['readFile']));
    }

    /**
     * Wire shape: every marker of every call of one turn carries the same `cache_control`, before and after the wave.
     */
    public function testEveryMarkerOfEveryCallOfTheTurnCarriesTheSameCacheControl(): void
    {
        $firstCallConversation = $this->conversation($this->ownerText(0));
        $laterCallConversation = $this->conversation(
            $this->ownerText(0),
            $this->callOfTurn(1, AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR, DelegateTool::NAME)
        );
        $cacheControlsOfCalls = [];
        foreach ([[$firstCallConversation, [DelegateTool::NAME]], [$laterCallConversation, ['readFile']]] as [$conversationOfCall, $offeredToolNames]) {
            $argusAIAgentConversation = self::instantiateWithoutConstructor(ArgusAIAgentConversation::class);
            $argusAIAgentConversation->anthropicPromptCacheWriteTtl = AIConversationModelCallsService::findAnthropicPromptCacheWriteTtlOfCall($conversationOfCall, $offeredToolNames);
            $wireMessages = $argusAIAgentConversation->convertPromptCacheBreakpointsToAnthropicCacheControl([
                ['role' => 'system', 'content' => [
                    ['type' => 'text', 'text' => 'base', 'prompt_cache_breakpoint' => true],
                    ['type' => 'text', 'text' => 'rest', 'prompt_cache_breakpoint' => true],
                ]],
                ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Draw 38 pictures.', 'prompt_cache_breakpoint' => true]]],
            ]);
            foreach ($wireMessages as $wireMessage) {
                foreach ($wireMessage['content'] as $contentPart) {
                    $cacheControlsOfCalls[] = $contentPart['cache_control'];
                }
            }
        }
        self::assertCount(6, $cacheControlsOfCalls);
        self::assertSame([['type' => 'ephemeral', 'ttl' => '1h']], array_values(array_unique($cacheControlsOfCalls, SORT_REGULAR)));
    }

    protected function ownerText(int $index): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->message = 'Draw 38 pictures for the flashcards.';
        $message->indexInConversation = $index;
        return $message;
    }

    protected function continuationSignal(int $index): AIConversationMessage
    {
        $message = $this->ownerText($index);
        $message->role = AIConversationMessage::ROLE_SYSTEM;
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $message->signalSource = AIConversationMessage::SIGNAL_SOURCE_TURN_CONTINUATION;
        return $message;
    }

    /** A completed tool call of the turn whose model call recorded `$promptCacheWriteTtl`. */
    protected function callOfTurn(int $index, string $promptCacheWriteTtl, string $toolName): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->message = '';
        $message->indexInConversation = $index;
        /** @var ToolCall $toolCall */
        $toolCall = self::instantiateWithoutConstructor(ToolCall::class);
        $toolCall->name = $toolName;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->arguments = [];
        $message->toolCall = $toolCall;
        $requestSnapshot = new RequestSnapshot();
        $requestSnapshot->promptCacheWriteTtl = $promptCacheWriteTtl;
        $message->requestSnapshot = $requestSnapshot;
        return $message;
    }

    protected function conversation(AIConversationMessage ...$rows): AIConversation
    {
        $messages = new AIConversationMessages();
        foreach ($rows as $row) {
            $messages->add($row);
        }
        $conversation = new AIConversation();
        $conversation->messages = $messages;
        return $conversation;
    }
}
