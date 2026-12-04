<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentSubAgentRunEndQuietWait;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The short wait at the head of a turn ends of background work opened
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationNotificationsService::waitForCloseBackgroundWorkEndsBeforeTheFirstModelCall()}):
 * it waits while any work whose end wakes the conversation runs (a background job counts like a sub-agent run), and it
 * counts the waiting resuming ends of every source of that role (a job end that arrives during the wait counts).
 */
class ShortWaitOverBackgroundWorkTest extends UnitTestCase
{
    public function testARunningBackgroundJobKeepsTheWaitAndItsEndCounts(): void
    {
        $messagesService = new ShortWaitMessagesServiceDouble();
        $messagesService->waitingCounts = [1, 1, 2, 2];
        $wakingWorkService = new ShortWaitWakingWorkServiceDouble();
        $wakingWorkService->answers = [true, false];
        $delegationNotificationsService = $this->buildService($messagesService, $wakingWorkService);

        $agentSubAgentRunEndQuietWait = $delegationNotificationsService->waitForCloseBackgroundWorkEndsBeforeTheFirstModelCall($this->buildRoot(), 'token-1');

        self::assertSame(1, $agentSubAgentRunEndQuietWait->runEndsArrivedDuringWait, 'the job end that arrived during the wait');
        self::assertSame(AgentSubAgentRunEndQuietWait::ENDED_NO_UNFINISHED_RUN, $agentSubAgentRunEndQuietWait->endReason, 'nothing waking runs any more');
        foreach ($messagesService->askedSourceLists as $askedSources) {
            self::assertContains(AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED, $askedSources);
            self::assertContains(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED, $askedSources);
            self::assertNotContains(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_WITHOUT_RESUME, $askedSources);
        }
    }

    public function testNothingWakingRunsNoWait(): void
    {
        $delegationNotificationsService = $this->buildService(new ShortWaitMessagesServiceDouble(), new ShortWaitWakingWorkServiceDouble());

        $agentSubAgentRunEndQuietWait = $delegationNotificationsService->waitForCloseBackgroundWorkEndsBeforeTheFirstModelCall($this->buildRoot(), 'token-1');

        self::assertSame(0, $agentSubAgentRunEndQuietWait->getWaitedMilliseconds());
        self::assertSame(AgentSubAgentRunEndQuietWait::ENDED_NO_UNFINISHED_RUN, $agentSubAgentRunEndQuietWait->endReason);
    }

    public function testTheStillRunningLineOfARunEndReadsTheUnreportedJobsOfTheParent(): void
    {
        $delegationNotificationsService = $this->buildService(new ShortWaitMessagesServiceDouble(), new ShortWaitWakingWorkServiceDouble());

        self::assertSame(1, $delegationNotificationsService->findOtherUnreportedBackgroundJobsOfParent($this->buildRoot()));
    }

    protected function buildService(ShortWaitMessagesServiceDouble $messagesService, ShortWaitWakingWorkServiceDouble $wakingWorkService): ShortWaitDelegationNotificationsServiceDouble
    {
        $delegationNotificationsService = new ShortWaitDelegationNotificationsServiceDouble();
        $delegationNotificationsService->messagesServiceOfTheTest = $messagesService;
        $delegationNotificationsService->runClaimsServiceOfTheTest = new ShortWaitRunClaimsServiceDouble();
        $delegationNotificationsService->wakingWorkServiceOfTheTest = $wakingWorkService;
        return $delegationNotificationsService;
    }

    protected function buildRoot(): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = 5401;
        return $conversation;
    }
}
