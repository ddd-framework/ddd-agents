<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Recall\ConversationSearchTimings;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Recall\AgentConversationRecallServiceWithFixedConversations;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A search across conversations records where its time went, one stage per part: the query embedding, each leg, the
 * fusion, the post-filters, the rerank, the hits; the recall of the `searchConversations` tool adds its own parts.
 */
class SearchAcrossConversationsTimingsTest extends UnitTestCase
{
    public function testASearchRecordsEveryPartOfThePipeline(): void
    {
        $semanticSearchService = new SemanticSearchServiceWithFixedLegs();
        $semanticSearchService->vectorMessages = [$this->buildMessage(11, 1, 'the bicycle tour'), $this->buildMessage(12, 2, 'a bicycle shop')];
        $semanticSearchService->nodeMessages = [$this->buildMessage(13, 3, 'compacted bicycle talk')];
        $semanticSearchService->keywordMessages = [$this->buildMessage(11, 1, 'the bicycle tour')];

        $hits = $semanticSearchService->searchAcrossConversations($this->buildAccount(), 'bicycle', 5);

        self::assertCount(3, $hits);
        $searchTimings = $semanticSearchService->getTimingsOfLastSearchAcrossConversations();
        self::assertInstanceOf(ConversationSearchTimings::class, $searchTimings);
        self::assertSame(
            ['embedQuery', 'readerRule', 'messageVectorLeg', 'nodeLeg', 'keywordLeg', 'fusion', 'postFilter', 'rerank', 'hits', 'total'],
            $searchTimings->getStageNames()
        );
        self::assertStringContainsString('messageVectorLeg;dur=', (string)$searchTimings->searchTimings);
        self::assertStringContainsString('fusion;dur=', (string)$searchTimings->searchTimings);
        self::assertMatchesRegularExpression('/messageVectorLeg;dur=\d+;n=2/', (string)$searchTimings->searchTimings);
        self::assertMatchesRegularExpression('/hits;dur=\d+;n=3/', (string)$searchTimings->searchTimings);
        self::assertNotNull($searchTimings->getStageMilliseconds('total'));
    }

    public function testASearchWithoutCandidatesEndsAfterThePostFilterAndABlankQueryRecordsNone(): void
    {
        $semanticSearchService = new SemanticSearchServiceWithFixedLegs();
        $semanticSearchService->searchAcrossConversations($this->buildAccount(), 'bicycle', 5);
        self::assertSame(
            ['embedQuery', 'readerRule', 'messageVectorLeg', 'nodeLeg', 'keywordLeg', 'fusion', 'postFilter', 'total'],
            $semanticSearchService->getTimingsOfLastSearchAcrossConversations()?->getStageNames()
        );

        $semanticSearchService->searchAcrossConversations($this->buildAccount(), '  ', 5);
        self::assertNull($semanticSearchService->getTimingsOfLastSearchAcrossConversations());
    }

    public function testTheRecallOfTheToolRecordsItsOwnParts(): void
    {
        $agentConversationRecallService = new AgentConversationRecallServiceWithFixedConversations();
        $conversation = new AIConversation();
        $conversation->id = 31;
        $conversation->accountId = 10;
        $agentConversationRecallService->candidateConversations = AIConversations::newInstance();
        $agentConversationRecallService->candidateConversations->add($conversation);

        $result = $agentConversationRecallService->searchConversations($this->buildAccount(), null, '', null, null, null, 5);

        self::assertSame(
            ['scope', 'candidates', 'rows', 'rows-conversationReads'],
            ConversationSearchTimings::fromSearchTimings($result->searchTimings)->getStageNames()
        );
    }

    public function testTheTimingsKeepTheirFormatAndTakeStagesOfAnotherSearchWithAPrefix(): void
    {
        $searchTimings = ConversationSearchTimings::fromSearchTimings(null);
        $searchTimings->addStageMilliseconds('scope', 3);
        $searchTimings->addStagesWithPrefix('search-', 'embedQuery;dur=120, nodeLeg;dur=4100;n=12');
        $searchTimings->addStageMilliseconds('rows', -1, 4);

        self::assertSame('scope;dur=3, search-embedQuery;dur=120, search-nodeLeg;dur=4100;n=12, rows;dur=0;n=4', $searchTimings->searchTimings);
        self::assertSame(['scope', 'search-embedQuery', 'search-nodeLeg', 'rows'], $searchTimings->getStageNames());
        self::assertSame(4100, $searchTimings->getStageMilliseconds('search-nodeLeg'));
        self::assertNull($searchTimings->getStageMilliseconds('rerank'));
    }

    protected function buildAccount(): Account
    {
        $account = new Account();
        $account->id = 10;
        return $account;
    }

    protected function buildMessage(int $messageId, int $conversationId, string $text): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $messageId;
        $message->aiConversationId = $conversationId;
        $message->message = $text;
        $message->changeHistory = new ChangeHistory();
        $message->changeHistory->createdTime = DateTime::fromString('2026-12-01 10:00:00');
        return $message;
    }
}
