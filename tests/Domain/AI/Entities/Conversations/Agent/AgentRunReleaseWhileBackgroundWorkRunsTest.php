<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRunRelease;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The releases of a turn while work whose end wakes the conversation still runs (a sub-agent run, a background job):
 * the answered release does everything {@see AgentRunRelease::afterAnswered()} does except letting the realtime status
 * fall to idle, and the no-work release keeps only the realtime status on RUNNING.
 */
class AgentRunReleaseWhileBackgroundWorkRunsTest extends UnitTestCase
{
    public function testTheAnsweredReleaseWhileWorkRunsDiffersFromTheAnsweredOneOnlyInTheStatus(): void
    {
        $whileWorkRuns = AgentRunRelease::afterAnsweredWhileBackgroundWorkRuns(false, 7);
        $answered = AgentRunRelease::afterAnswered(false, 7);

        self::assertSame(AIConversationTurnEvent::OUTCOME_ANSWERED, $whileWorkRuns->turnEndOutcome);
        self::assertSame(AIConversationRunState::IDLE, $whileWorkRuns->runState);
        self::assertSame(0, $whileWorkRuns->resumeAttempts);
        self::assertTrue($whileWorkRuns->runsSettledTurnFollowUps, 'schedule record, memory, supervisor, Slack answers, sandbox flush, ticket note');
        self::assertFalse($whileWorkRuns->reFiresAfterRelease);
        self::assertSame(AgentRunRelease::WAITING_SIGNAL_PROBE_BEFORE_PUBLISH, $whileWorkRuns->waitingSignalProbe);
        self::assertSame(7, $whileWorkRuns->waitingSignalProbeAboveIndex);
        self::assertSame('answeredWhileBackgroundWorkRuns', $whileWorkRuns->waitingSignalProbeTraceBranch);
        self::assertSame(AIConversationRealtimeSignalService::STATUS_RUNNING, $whileWorkRuns->realtimeStatus, 'the indicator stays until the last end is answered');
        self::assertSame(AIConversationRealtimeSignalService::STATUS_IDLE, $answered->realtimeStatus);

        $whileWorkRunsFields = get_object_vars($whileWorkRuns);
        $answeredFields = get_object_vars($answered);
        unset($whileWorkRunsFields['realtimeStatus'], $whileWorkRunsFields['waitingSignalProbeTraceBranch'], $answeredFields['realtimeStatus'], $answeredFields['waitingSignalProbeTraceBranch']);
        self::assertEquals($answeredFields, $whileWorkRunsFields, 'every other field as after an answered turn');
    }

    public function testOwnerInputThatArrivedMidTurnReFiresInsteadOfProbing(): void
    {
        $runRelease = AgentRunRelease::afterAnsweredWhileBackgroundWorkRuns(true, 7);

        self::assertTrue($runRelease->reFiresAfterRelease);
        self::assertSame(AgentRunRelease::WAITING_SIGNAL_PROBE_NONE, $runRelease->waitingSignalProbe);
        self::assertSame(AIConversationRealtimeSignalService::STATUS_RUNNING, $runRelease->realtimeStatus);
        self::assertTrue($runRelease->runsSettledTurnFollowUps);
    }

    public function testTheNoWorkReleaseKeepsOnlyTheStatusOnRunningWhileWorkRuns(): void
    {
        $withoutWakingWork = AgentRunRelease::afterNoWork(false, false, 9);
        $withWakingWork = AgentRunRelease::afterNoWork(false, false, 9, true);

        self::assertSame(AIConversationRealtimeSignalService::STATUS_IDLE, $withoutWakingWork->realtimeStatus);
        self::assertSame(AIConversationRealtimeSignalService::STATUS_RUNNING, $withWakingWork->realtimeStatus);
        self::assertFalse($withWakingWork->reFiresAfterRelease, 'nothing is owed: no re-fire');
        self::assertFalse($withWakingWork->promotesQueuedDelegations, 'only an unfinished batch promotes its queue');
        self::assertSame(AIConversationRunState::IDLE, $withWakingWork->runState);
        self::assertSame($withoutWakingWork->waitingSignalProbe, $withWakingWork->waitingSignalProbe);
        self::assertSame($withoutWakingWork->turnEndRecordedLate, $withWakingWork->turnEndRecordedLate);
    }
}
