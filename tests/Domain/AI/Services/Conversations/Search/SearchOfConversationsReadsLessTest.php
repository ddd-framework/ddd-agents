<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Recall\AgentConversationRecallServiceWithFixedConversations;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * A search across conversations reads no more than its rerank can use: each leg reads at most the bound of
 * candidates per leg (a setting), the query text is embedded once per scope for a while, and a host's override of a
 * per-item read keeps working after the reads were batched.
 */
class SearchOfConversationsReadsLessTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testEachLegReadsAtMostTheBoundOfCandidatesAndNeverFewerThanTheLimit(): void
    {
        $semanticSearchService = new SemanticSearchService();

        self::assertSame(80, SemanticSearchService::MAX_CANDIDATES_PER_LEG, 'twice the rerank window');
        self::assertSame(40, $semanticSearchService->calculateCandidatesPerLeg(5), 'a small limit keeps its over-fetch');
        self::assertSame(80, $semanticSearchService->calculateCandidatesPerLeg(24), 'the tool asked for 192 rows per leg');
        self::assertSame(120, $semanticSearchService->calculateCandidatesPerLeg(120), 'never fewer than the limit');
        self::assertSame(8, $semanticSearchService->calculateCandidatesPerLeg(0));

        Config::overrideSettingForTest(SemanticSearchService::MAX_CANDIDATES_PER_LEG_SETTING, 200);
        self::assertSame(192, $semanticSearchService->calculateCandidatesPerLeg(24), 'a host widens the window');
        Config::overrideSettingForTest(SemanticSearchService::MAX_CANDIDATES_PER_LEG_SETTING, 0);
        self::assertSame(80, $semanticSearchService->calculateCandidatesPerLeg(24), 'no valid setting keeps the default');
    }

    public function testTheSameQueryTextIsEmbeddedOnceAndAFailureIsNeverKept(): void
    {
        $semanticSearchService = new SemanticSearchServiceCountingQueryEmbeddings();
        $semanticSearchService->failingQueryTexts = ['no vector'];

        $firstEmbedding = $semanticSearchService->embedQueryOrEmptyEmbeddingForTest('bicycle tour');
        $secondEmbedding = $semanticSearchService->embedQueryOrEmptyEmbeddingForTest('  bicycle tour ');
        $semanticSearchService->embedQueryOrEmptyEmbeddingForTest('train ride');
        self::assertTrue($semanticSearchService->embedQueryOrEmptyEmbeddingForTest('no vector')->isEmpty());
        self::assertTrue($semanticSearchService->embedQueryOrEmptyEmbeddingForTest('no vector')->isEmpty());

        self::assertSame($firstEmbedding->vectorValues, $secondEmbedding->vectorValues);
        self::assertSame(1, $semanticSearchService->embeddingCallCountsByQueryText['bicycle tour']);
        self::assertSame(1, $semanticSearchService->embeddingCallCountsByQueryText['train ride']);
        self::assertSame(2, $semanticSearchService->embeddingCallCountsByQueryText['no vector'], 'a failed embedding is asked again');

        $semanticSearchService->forgetReusableQueryEmbeddings();
        $semanticSearchService->embedQueryOrEmptyEmbeddingForTest('bicycle tour');
        self::assertSame(2, $semanticSearchService->embeddingCallCountsByQueryText['bicycle tour']);
    }

    public function testAtMostTheBoundOfQueryTextsIsKept(): void
    {
        $semanticSearchService = new SemanticSearchServiceCountingQueryEmbeddings();
        for ($queryNumber = 0; $queryNumber <= SemanticSearchService::MAX_REUSED_QUERY_EMBEDDINGS; $queryNumber++) {
            $semanticSearchService->embedQueryOrEmptyEmbeddingForTest('query ' . $queryNumber);
        }
        $semanticSearchService->embedQueryOrEmptyEmbeddingForTest('query 0');
        $semanticSearchService->embedQueryOrEmptyEmbeddingForTest('query ' . SemanticSearchService::MAX_REUSED_QUERY_EMBEDDINGS);

        self::assertSame(2, $semanticSearchService->embeddingCallCountsByQueryText['query 0'], 'the oldest text was dropped');
        self::assertSame(1, $semanticSearchService->embeddingCallCountsByQueryText['query ' . SemanticSearchService::MAX_REUSED_QUERY_EMBEDDINGS]);
    }

    public function testAHostsReadOfOneGroupConversationIsStillAskedPerGroup(): void
    {
        $semanticSearchService = new SemanticSearchServiceLoadingGroupConversationsOneByOne();

        $conversations = $semanticSearchService->loadConversationsForGroups([3, 101, 5]);

        self::assertSame([3, 101, 5], $semanticSearchService->loadedConversationIds);
        self::assertSame(2, $conversations->count());
    }

    public function testAHostsReadOfOneFoundConversationIsStillAskedPerConversation(): void
    {
        $agentConversationRecallService = new AgentConversationRecallServiceWithFixedConversations();
        $agentConversationRecallService->candidateConversations = AIConversations::newInstance();
        foreach ([31 => 10, 32 => 20] as $conversationId => $accountId) {
            $conversation = new AIConversation();
            $conversation->id = $conversationId;
            $conversation->accountId = $accountId;
            $agentConversationRecallService->candidateConversations->add($conversation);
        }
        $account = new Account();
        $account->id = 10;
        $readTogether = new ReflectionMethod($agentConversationRecallService, 'findConversationsOfSearchAmong');

        /** @var AIConversations $conversations */
        $conversations = $readTogether->invoke($agentConversationRecallService, [31, 32, 33], $account, []);

        self::assertSame(1, $conversations->count(), 'the host\'s scope: the account\'s own conversation only');
        self::assertSame(31, (int)$conversations->first()?->id);
    }
}
