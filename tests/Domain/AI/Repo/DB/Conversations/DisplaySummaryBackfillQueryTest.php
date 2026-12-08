<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\DB\Conversations;

use DDD\Domain\AI\Entities\Conversations\Summaries\AIConversationSummaryBackfillScope;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The query of the display-summary backfill (DQL only — no database): the root conversations a history list shows,
 * with owner or assistant text, without a summary (or, rebuilding, every one whose title was not edited by hand),
 * newest first, narrowed only by what the scope names.
 */
class DisplaySummaryBackfillQueryTest extends UnitTestCase
{
    public function testTheDefaultScopeSelectsTheVisibleRootConversationsWithTextAndWithoutASummary(): void
    {
        $alias = DBAIConversations::getBaseModelAlias();
        $queryBuilder = DBAIConversations::buildDisplaySummaryBackfillQueryBuilder(AIConversationSummaryBackfillScope::newInstance());
        $dql = $queryBuilder->getDQL();

        self::assertStringStartsWith("SELECT $alias.id FROM", $dql);
        self::assertStringContainsString("$alias.rootConversationId IS NULL", $dql, 'root conversations only');
        self::assertStringContainsString("$alias.deletedAt IS NULL", $dql, 'never a conversation the owner deleted');
        self::assertStringContainsString("$alias.supervisedConversationId IS NULL", $dql, 'no supervisor conversation');
        self::assertStringContainsString(':customerHiddenPurposeNames', $dql, 'no purpose a customer never sees');
        self::assertStringContainsString("$alias.summary IS NULL", $dql);
        self::assertStringNotContainsString('manuallyEdited', $dql);
        self::assertStringContainsString('summaryBackfillTextRow.role IN (:summaryBackfillTextRoles)', $dql, 'a conversation without text has nothing to summarize');
        self::assertStringContainsString("ORDER BY $alias.id DESC", $dql);
        self::assertSame(AIConversationSummaryBackfillScope::DEFAULT_LIMIT, $queryBuilder->getMaxResults());
        foreach (['summaryBackfillAgentSpaceId', 'summaryBackfillAccountId', 'summaryBackfillConversationIds', 'summaryBackfillCreatedFrom', 'summaryBackfillCreatedUntil'] as $unusedParameterName) {
            self::assertStringNotContainsString($unusedParameterName, $dql);
        }
    }

    public function testARebuildTakesEveryConversationButOneWithATitleEditedByHand(): void
    {
        $alias = DBAIConversations::getBaseModelAlias();
        $aIConversationSummaryBackfillScope = AIConversationSummaryBackfillScope::newInstance();
        $aIConversationSummaryBackfillScope->includeConversationsWithSummary = true;

        $dql = DBAIConversations::buildDisplaySummaryBackfillQueryBuilder($aIConversationSummaryBackfillScope)->getDQL();

        self::assertStringContainsString("($alias.summary IS NULL OR JSON_FIELD_TEXT($alias.summary, 'manuallyEdited') IS NULL OR JSON_FIELD_TEXT($alias.summary, 'manuallyEdited') <> 'true')", $dql);
    }

    public function testTheScopeNarrowsBySpaceAccountIdsWindowAndLimit(): void
    {
        $alias = DBAIConversations::getBaseModelAlias();
        $aIConversationSummaryBackfillScope = AIConversationSummaryBackfillScope::newInstance();
        $aIConversationSummaryBackfillScope->agentSpaceId = 12;
        $aIConversationSummaryBackfillScope->accountId = 7;
        $aIConversationSummaryBackfillScope->conversationIds = [101, 0, 101, 102];
        $aIConversationSummaryBackfillScope->createdFrom = DateTime::fromString('2026-12-01 00:00:00');
        $aIConversationSummaryBackfillScope->createdUntil = DateTime::fromString('2026-12-07 23:50:00');
        $aIConversationSummaryBackfillScope->limit = 0;

        $queryBuilder = DBAIConversations::buildDisplaySummaryBackfillQueryBuilder($aIConversationSummaryBackfillScope);
        $dql = $queryBuilder->getDQL();

        self::assertStringContainsString("$alias.agentSpaceId = :summaryBackfillAgentSpaceId", $dql);
        self::assertStringContainsString("$alias.accountId = :summaryBackfillAccountId", $dql);
        self::assertStringContainsString("$alias.id IN (:summaryBackfillConversationIds)", $dql);
        self::assertSame([101, 102], $queryBuilder->getParameter('summaryBackfillConversationIds')->getValue());
        self::assertSame('2026-12-01 00:00:00', $queryBuilder->getParameter('summaryBackfillCreatedFrom')->getValue());
        self::assertSame('2026-12-07 23:50:00', $queryBuilder->getParameter('summaryBackfillCreatedUntil')->getValue());
        self::assertNull($queryBuilder->getMaxResults(), 'limit 0 = all');
    }
}
