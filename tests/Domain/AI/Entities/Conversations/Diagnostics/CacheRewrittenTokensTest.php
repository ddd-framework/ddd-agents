<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Diagnostics;

use DDD\Domain\AI\Entities\Conversations\Diagnostics\PromptCacheDiffReport;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunFigures;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use PHPUnit\Framework\TestCase;

/** A prefix the call before had in the cache and this call writes again is counted as re-written (an expired entry). */
class CacheRewrittenTokensTest extends TestCase
{
    public function testOnlyTheTokensThePreviousCallHadCachedCountAsRewritten(): void
    {
        self::assertSame(0, PromptCacheDiffReport::countRewrittenCacheTokens(null, null, 0, 20000), 'the first call writes, never re-writes');
        self::assertSame(0, PromptCacheDiffReport::countRewrittenCacheTokens(20000, 0, 20000, 1500), 'an append: the new tail is written');
        self::assertSame(20000, PromptCacheDiffReport::countRewrittenCacheTokens(18000, 2000, 0, 21500), 'expired: the whole prefix again');
        self::assertSame(0, PromptCacheDiffReport::countRewrittenCacheTokens(18000, 2000, 0, 0), 'no write, no re-write');
    }

    public function testTheRunFiguresCountEachConversationOnItsOwn(): void
    {
        $conversation = new AIConversation();
        $messages = new AIConversationMessages();
        foreach ([[1, 0, 20000], [1, 20000, 500], [2, 0, 15000], [1, 0, 20500]] as $position => [$conversationId, $cached, $written]) {
            $message = new AIConversationMessage();
            $message->indexInConversation = $position;
            $message->aiConversationId = $conversationId;
            $message->inputTokens = $cached + $written + 100;
            $message->outputTokens = 10;
            $message->cachedInputTokens = $cached;
            $message->cacheWriteTokens = $written;
            $message->messageType = AIConversationMessage::MESSAGE_TEXT;
            $message->role = AIConversationMessage::ROLE_ASSISTANT;
            $messages->add($message);
        }
        $conversation->messages = $messages;

        $agentEvalRunFigures = AgentEvalRunFigures::fromConversation($conversation);

        self::assertSame(56000, $agentEvalRunFigures->cacheWriteTokens);
        self::assertSame(20500, $agentEvalRunFigures->cacheRewrittenTokens, 'the sub-agent\'s first write is no re-write of the root');
    }

    public function testTheBudgetFailsOnAReWriteAndOnTheWallTime(): void
    {
        $agentEvalRunFigures = new AgentEvalRunFigures();
        $agentEvalRunFigures->cacheWriteTokens = 90000;
        $agentEvalRunFigures->cacheRewrittenTokens = 20500;
        $agentEvalRunFigures->outputTokens = 12000;
        $agentEvalRunFigures->conversationWallSeconds = 420.0;
        $failures = \DDD\Domain\AI\Entities\Evals\AgentEvalPerformanceBudget::fromBudgetBlock([
            'maxCacheWriteTokens' => 100000,
            'maxCacheRewrittenTokens' => 0,
            'maxOutputTokens' => 25000,
            'maxConversationWallSeconds' => 360,
        ])->evaluateFigures($agentEvalRunFigures);
        self::assertSame([
            'performance: conversationWallSeconds is 420, the budget allows 360',
            'performance: cacheRewrittenTokens is 20500, the budget allows 0',
        ], $failures);
    }
}
