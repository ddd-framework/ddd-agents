<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Summaries;

use DDD\Tests\Agents\Support\IntegrationTestCase;
use RuntimeException;

/**
 * A turn whose loop throws (a provider error, a budget refusal, a crash in a tool) used to skip the summary refresh
 * that follows the loop: the owner's message stayed in the history under an empty card for good. The refresh now runs
 * before the error goes on — async on the worker path, inline on the console path — and only with side work on.
 */
class FailedTurnStillAsksForTheSummaryTest extends IntegrationTestCase
{
    public function testAFailedWorkerTurnAsksForTheSummaryAsyncAndThenThrows(): void
    {
        $failingTurnAgentService = new FailingTurnAgentServiceDouble();
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('Show me the open offers'),
        );
        $conversation->id = null;

        try {
            $failingTurnAgentService->generateAgentReply($conversation, compactAsync: true);
            self::fail('the turn error goes on');
        } catch (RuntimeException $turnError) {
            self::assertSame(FailingTurnAgentServiceDouble::LOOP_FAILURE_MESSAGE, $turnError->getMessage());
        }
        self::assertSame([true], $failingTurnAgentService->summaryRefreshes);
    }

    public function testWithoutSideWorkAFailedTurnAsksForNoSummary(): void
    {
        $failingTurnAgentService = new FailingTurnAgentServiceDouble();
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('Show me the open offers'),
        );
        $conversation->id = null;

        try {
            $failingTurnAgentService->generateAgentReply($conversation, sideWorkEnabled: false);
            self::fail('the turn error goes on');
        } catch (RuntimeException) {
        }
        self::assertSame([], $failingTurnAgentService->summaryRefreshes);
    }
}
