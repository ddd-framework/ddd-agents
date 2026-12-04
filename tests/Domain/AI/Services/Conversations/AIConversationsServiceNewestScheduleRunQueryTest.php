<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The newest run of a schedule (the seed of the next run, the owner notice, the guard "is the previous run still in
 * progress?") is its newest ROOT run (DQL only — no database): a delegation child inherits the schedule id with a
 * higher id and is no run of its own, as in the read of the earlier runs.
 */
class AIConversationsServiceNewestScheduleRunQueryTest extends UnitTestCase
{
    public function testTheNewestRunOfAScheduleIsItsNewestRootRun(): void
    {
        $baseModelAlias = DBAIConversation::getBaseModelAlias();

        $queryBuilder = (new AIConversationsService())->buildNewestScheduleRunQueryBuilder(77);

        $dql = $queryBuilder->getDQL();
        self::assertStringContainsString("$baseModelAlias.scheduleId = :scheduleId", $dql);
        self::assertStringContainsString("$baseModelAlias.delegatedFromMessageId IS NULL", $dql, 'a delegation child is no run of its own');
        self::assertStringContainsString("ORDER BY $baseModelAlias.id DESC", $dql);
        self::assertSame(77, $queryBuilder->getParameter('scheduleId')->getValue());
        self::assertSame(1, $queryBuilder->getMaxResults());
    }
}
