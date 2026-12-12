<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Pure-logic tests for the shared search primitive: the excerpt windowing (what the UI/agent sees) and the
 * Reciprocal-Rank-Fusion of the two candidate rankings. No DB/embedding — the retrieval seam is exercised by the
 * integration path; here we pin the deterministic, framework-free parts.
 */
class SemanticSearchServiceTest extends UnitTestCase
{
    protected function service(): SemanticSearchService
    {
        return $this->instantiateWithoutConstructor(SemanticSearchService::class);
    }

    public function testFullTextWhenExcerptCharsZero(): void
    {
        $text = 'The whole message is returned verbatim for the agent path.';
        $this->assertSame($text, $this->service()->windowExcerpt($text, 'agent', 0));
    }

    public function testFullTextWhenShorterThanWindow(): void
    {
        $text = 'short message';
        $this->assertSame($text, $this->service()->windowExcerpt($text, 'message', 200));
    }

    public function testWindowsAroundTheFirstQueryTermWithEllipses(): void
    {
        $text = str_repeat('alpha ', 40) . 'CAMPAIGN for the bakery ' . str_repeat('omega ', 40);
        $excerpt = $this->service()->windowExcerpt($text, 'campaign bakery', 60);

        $this->assertStringContainsStringIgnoringCase('campaign', $excerpt);
        $this->assertStringStartsWith('…', $excerpt);   // trimmed on the left
        $this->assertStringEndsWith('…', $excerpt);      // trimmed on the right
        $this->assertLessThanOrEqual(62, mb_strlen($excerpt));
    }

    public function testHeadWindowWhenNoQueryTermMatches(): void
    {
        $text = str_repeat('lorem ipsum dolor ', 30);
        $excerpt = $this->service()->windowExcerpt($text, 'zzz nonexistent', 50);

        $this->assertStringEndsWith('…', $excerpt);
        $this->assertStringStartsWith('lorem', $excerpt);
    }

    public function testReciprocalRankFusionRewardsAgreementAcrossLists(): void
    {
        // id 7 is high in BOTH lists → must rank first; id 2 only in the direct list; id 9 only in the node list.
        $fused = $this->invokeMethod($this->service(), 'reciprocalRankFusion', [[[2, 7, 5], [9, 7, 4]]]);

        $this->assertSame(7, $fused[0]); // appears near the top of both → highest fused score
        $this->assertContains(2, $fused);
        $this->assertContains(9, $fused);
    }

    public function testReciprocalRankFusionOrdersEqualScoresByTheHigherIdWhateverTheListOrder(): void
    {
        $fusedFromOneOrder = $this->invokeMethod($this->service(), 'reciprocalRankFusion', [[[3], [8]]]);
        $fusedFromOtherOrder = $this->invokeMethod($this->service(), 'reciprocalRankFusion', [[[8], [3]]]);

        $this->assertSame([8, 3], $fusedFromOneOrder);
        $this->assertSame([8, 3], $fusedFromOtherOrder);
    }

    public function testTheRecencyRankingOrdersEqualTimesByTheHigherId(): void
    {
        $sameTime = '2026-12-01 10:00:00';
        $messagesById = [
            4 => $this->buildMessage(4, 1, 'a', $sameTime),
            9 => $this->buildMessage(9, 1, 'b', $sameTime),
            6 => $this->buildMessage(6, 1, 'c', '2026-12-02 10:00:00'),
        ];

        $this->assertSame([6, 9, 4], $this->invokeMethod($this->service(), 'recencyRanking', [$messagesById]));
    }

    public function testTheRerankWindowHoldsAtMostFourCandidatesOfOneConversationInFront(): void
    {
        $candidates = [];
        foreach (range(1, 6) as $messageId) {
            $candidates[] = $this->buildMessage($messageId, 1, 'long chat');
        }
        $candidates[] = $this->buildMessage(20, 2, 'other chat');
        $candidates[] = $this->buildMessage(30, 3, 'third chat');

        $spread = $this->invokeMethod($this->service(), 'spreadCandidatesOverConversations', [$candidates, SemanticSearchService::MAX_RERANK_CANDIDATES_PER_CONVERSATION]);

        $this->assertSame([1, 2, 3, 4, 20, 30, 5, 6], array_map(static fn (AIConversationMessage $message): int => (int)$message->id, $spread));
    }

    public function testAMessageHoldingEveryQueryWordIsKeptAfterTheRerankVerdict(): void
    {
        $keptByTheRerank = $this->buildMessage(1, 1, 'The Bicycle tour in May');
        $droppedLiteralMatch = $this->buildMessage(2, 2, 'my bicycle needs a tour check');
        $droppedLooseMatch = $this->buildMessage(3, 3, 'a bicycle only');
        $candidates = [$keptByTheRerank, $droppedLooseMatch, $droppedLiteralMatch];

        $ranked = $this->invokeMethod($this->service(), 'withMessagesHoldingEveryQueryWordAppended', [[$keptByTheRerank], $candidates, 'bicycle tour']);

        $this->assertSame([1, 2], array_map(static fn (AIConversationMessage $message): int => (int)$message->id, $ranked));
    }

    public function testAQueryWithoutASearchableWordKeepsTheVerdictAsItIs(): void
    {
        $candidate = $this->buildMessage(2, 2, 'is a it');

        $this->assertSame([], $this->invokeMethod($this->service(), 'withMessagesHoldingEveryQueryWordAppended', [[], [$candidate], 'is a']));
    }

    public function testTheRerankVerdictCacheKeyFollowsTheQueryAndTheCandidateTexts(): void
    {
        $service = $this->service();
        $key = $this->invokeMethod($service, 'buildRerankVerdictCacheKey', ['bicycle', ['a', 'b']]);

        $this->assertSame($key, $this->invokeMethod($service, 'buildRerankVerdictCacheKey', [' bicycle ', ['a', 'b']]));
        $this->assertNotSame($key, $this->invokeMethod($service, 'buildRerankVerdictCacheKey', ['bicycle', ['b', 'a']]));
        $this->assertNotSame($key, $this->invokeMethod($service, 'buildRerankVerdictCacheKey', ['tour', ['a', 'b']]));
        $this->assertStringStartsWith(SemanticSearchService::RERANK_VERDICT_CACHE_KEY_PREFIX, $key);
    }

    protected function buildMessage(int $messageId, int $conversationId, string $text, ?string $createdTime = null): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $messageId;
        $message->aiConversationId = $conversationId;
        $message->message = $text;
        if ($createdTime !== null) {
            $message->changeHistory = new ChangeHistory();
            $message->changeHistory->createdTime = DateTime::fromString($createdTime);
        }
        return $message;
    }
}
