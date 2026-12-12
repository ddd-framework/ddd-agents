<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\LocalSituation;

use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The local situation lives in the cached system content: only an inbound that starts a turn reads it anew. An inbound
 * inside a running turn (a chunk's continuation, a run end) leaves it — a refresh there wrote the whole prefix again
 * (measured after a checkpoint: 115k and then 107k written on two calls in a row, the second reading only the 27k up
 * to the base prompt, with the thinking blocks bound to the old prefix dropped).
 */
class LocalSituationRefreshOnlyAtTurnStartTest extends UnitTestCase
{
    public function testATurnStartRefreshesTheLocalSituation(): void
    {
        $localSituationRefreshCountingConversationsService = new LocalSituationRefreshCountingConversationsService();
        $localSituationRefreshCountingConversationsService->recordInboundMessageActivity($this->storedConversation());
        self::assertSame(1, $localSituationRefreshCountingConversationsService->localSituationRefreshCount);
    }

    public function testAnInboundInsideARunningTurnLeavesIt(): void
    {
        $localSituationRefreshCountingConversationsService = new LocalSituationRefreshCountingConversationsService();
        $localSituationRefreshCountingConversationsService->recordInboundMessageActivity($this->storedConversation(), stampAgentTurnOwed: true, startsATurn: false);
        $localSituationRefreshCountingConversationsService->recordInboundMessageActivity($this->storedConversation(), startsATurn: false);
        self::assertSame(0, $localSituationRefreshCountingConversationsService->localSituationRefreshCount);
    }

    protected function storedConversation(): ActivityStampWithoutDatabaseConversation
    {
        $conversation = new ActivityStampWithoutDatabaseConversation();
        $conversation->id = 4711;
        return $conversation;
    }
}
