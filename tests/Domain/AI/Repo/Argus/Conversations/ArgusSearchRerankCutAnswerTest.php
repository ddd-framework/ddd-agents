<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Repo\Argus\Conversations\ArgusSearchRerank;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusApiOperation;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A rerank answer that breaks off (`{"ranking":`) or is no ranking gives no verdict — the search keeps the vector order
 * (fail safe) — and is told as a warning with the finish reason, the provider and the token counts instead of being
 * swallowed; a whole ranking stays a verdict without a warning. The rerank is never sent to the providers whose answers
 * end one token early.
 */
class ArgusSearchRerankCutAnswerTest extends UnitTestCase
{
    public function testACutAnswerIsNoVerdictAndIsLoggedWithItsFinishReason(): void
    {
        $searchRerank = $this->handle('{"ranking":', 'length', 'MAX_TOKENS');

        self::assertFalse($searchRerank->reranked, 'no verdict: the caller keeps the vector order');
        self::assertSame([], $searchRerank->rankedIndices);
        self::assertCount(1, $searchRerank->loggedWarnings);
        $warning = $searchRerank->loggedWarnings[0];
        self::assertSame($searchRerank->unrankedReason, $warning);
        self::assertStringStartsWith('the ranking answer was cut (', $warning);
        foreach (['finish_reason=length', 'native_finish_reason=MAX_TOKENS', 'provider=Google', 'model=openai/gpt-oss-120b', 'completion_tokens=212', 'reasoning_tokens=205', 'candidates=3', '{"ranking":'] as $expectedFact) {
            self::assertStringContainsString($expectedFact, $warning);
        }
    }

    public function testAnAnswerThatBreaksOffIsCutWhateverTheFinishReasonSays(): void
    {
        $searchRerank = $this->handle('{"ranking":["c1",', 'stop', null);

        self::assertFalse($searchRerank->reranked);
        self::assertStringStartsWith('the ranking answer was cut (finish_reason=stop', (string)$searchRerank->unrankedReason);
    }

    public function testAnAnswerWithoutARankingIsLoggedAsUnparseable(): void
    {
        $searchRerank = $this->handle('{"answer":"c1"}', 'stop', null);

        self::assertFalse($searchRerank->reranked);
        self::assertStringStartsWith('the ranking answer is no JSON object with a ranking (finish_reason=stop', (string)$searchRerank->unrankedReason);
    }

    public function testAWholeRankingIsAVerdictWithoutAWarning(): void
    {
        $searchRerank = $this->handle('{"ranking":["c2","c0"]}', 'stop', null);

        self::assertTrue($searchRerank->reranked);
        self::assertSame([2, 0], $searchRerank->rankedIndices);
        self::assertNull($searchRerank->unrankedReason);
        self::assertSame([], $searchRerank->loggedWarnings);
    }

    public function testTheRerankIsNeverSentToTheProvidersThatCutItsAnswer(): void
    {
        $searchRerank = ArgusSearchRerank::newInstance();
        $resolveProviderPreference = new ReflectionMethod($searchRerank, 'resolveOpenRouterProviderPreference');

        $providerPreference = $resolveProviderPreference->invoke($searchRerank, $searchRerank->getArgusLanguageModelInstance(), null);
        self::assertSame(ArgusSearchRerank::IGNORED_OPENROUTER_PROVIDERS, $providerPreference['ignore']);
        self::assertContains('google-vertex', $providerPreference['ignore']);
        self::assertSame('throughput', $providerPreference['sort'], 'the speed sort over the other hosts stays');

        ArgusSearchRerank::forceProviderOrder(['google-vertex']);
        try {
            $pinnedPreference = $resolveProviderPreference->invoke($searchRerank, $searchRerank->getArgusLanguageModelInstance(), null);
        } finally {
            ArgusSearchRerank::resetProviderOrderOverrideForNewJob();
        }
        self::assertArrayNotHasKey('ignore', $pinnedPreference, 'a console pin is an explicit choice');
    }

    protected function handle(string $answerText, string $finishReason, ?string $nativeFinishReason): ArgusSearchRerankRecordingWarningsDouble
    {
        $searchRerank = new ArgusSearchRerankRecordingWarningsDouble();
        $searchRerank->query = 'invoice of march';
        $searchRerank->candidateTexts = ['first candidate', 'second candidate', 'third candidate'];
        $choice = (object)[
            'finish_reason' => $finishReason,
            'index' => 0,
            'message' => (object)['role' => 'assistant', 'content' => $answerText],
        ];
        if ($nativeFinishReason !== null) {
            $choice->native_finish_reason = $nativeFinishReason;
        }
        $responseBody = (object)[
            'id' => 'gen-test',
            'provider' => 'Google',
            'model' => 'openai/gpt-oss-120b',
            'choices' => [$choice],
            'usage' => (object)[
                'prompt_tokens' => 400,
                'completion_tokens' => 212,
                'completion_tokens_details' => (object)['reasoning_tokens' => 205],
            ],
        ];
        /** @var ArgusApiOperation $apiOperation */
        $apiOperation = (new ReflectionClass(ArgusApiOperation::class))->newInstanceWithoutConstructor();
        $apiOperation->responseStatusCode = 200;
        $searchRerank->handleLoadResponseInternal($responseBody, $apiOperation);
        return $searchRerank;
    }
}
