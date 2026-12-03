<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleTransition;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Eligibility\AgentAutomationEligibilityService;
use DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService;
use DDD\Domain\AI\Services\Conversations\Schedules\ScheduleBudgetPotsService;
use DDD\Domain\Base\Entities\StaticRegistry;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * An occurrence that was claimed but never ran is no fire (Core findings on the has-work pre-check, 2026-12-01):
 * its refund puts `lastFiredAt` back to the value before the claim — only while the row still carries the claim's
 * stamp — so the once-per-hour rule of a manual fire never counts from an occurrence that did nothing, and an eval
 * schedule is never asked whether there is work: its runs always run.
 */
class AIConversationSchedulesServiceRefundedClaimIsNoFireTest extends IntegrationTestCase
{
    protected const int SCHEDULE_ID = 4432;

    protected const int ACCOUNT_ID = 34;

    protected const int AGENT_SPACE_ID = 7;

    protected const string FIRED_THE_DAY_BEFORE = '2026-11-30 07:00:00';

    protected ScheduleBudgetPotsServiceWithScriptedPotDouble $scheduleBudgetPotsService;

    protected AgentServiceRecordingDrivesDouble $agentService;

    protected ScheduleRunPurposeWithScriptedWorkDouble $runPurpose;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scheduleBudgetPotsService = new ScheduleBudgetPotsServiceWithScriptedPotDouble();
        $this->agentService = new AgentServiceRecordingDrivesDouble();
        $this->runPurpose = new ScheduleRunPurposeWithScriptedWorkDouble();
        $this->replaceService(AgentAutomationEligibilityService::class, new AutomationEligibilityServiceWithScriptedStateDouble());
        $this->replaceService(ScheduleBudgetPotsService::class, $this->scheduleBudgetPotsService);
        $this->replaceService(AIConversationAgentService::class, $this->agentService);
        $this->replaceService(AIConversationPurposesService::class, new PurposesServiceWithScriptedRunPurposeDouble($this->runPurpose));
        $this->replaceService(AIConversationsService::class, new ConversationsServiceWithScheduleRunDouble(null));
        StaticRegistry::$entityServices = [];
    }

    protected function onTearDown(): void
    {
        StaticRegistry::$entityServices = [];
    }

    public function testAnOccurrenceWithNothingToDoPutsLastFiredAtBackSoTheScheduleCanStillBeFiredByHand(): void
    {
        $this->runPurpose->scriptedHasWork = false;
        $schedulesService = $this->buildSchedulesService();
        $schedule = $this->buildDueSchedule(new DateTime(static::FIRED_THE_DAY_BEFORE));

        self::assertTrue($schedulesService->claimFireOccurrence($schedule));
        $claimStamp = $schedule->lastFiredAt->format('Y-m-d H:i:s');
        $occurrenceSpawn = $schedulesService->spawnRunConversationForClaimedSchedule($schedule);

        self::assertSame(AIConversationSchedulesService::OCCURRENCE_SKIP_REASON_NOTHING_TO_DO, $occurrenceSpawn->skipReason);
        self::assertSame(
            ['claim ' . static::SCHEDULE_ID, 'lastFiredAt back to ' . static::FIRED_THE_DAY_BEFORE . ' where it is ' . $claimStamp, 'iteration back'],
            $schedulesService->recordedClaimAndRefundWrites
        );
        self::assertSame(static::FIRED_THE_DAY_BEFORE, $schedule->lastFiredAt->format('Y-m-d H:i:s'), 'lastFiredAt stays the last run');
        $runNowTransition = $schedule->buildTransitionTo(AIConversationScheduleTransition::OPERATION_RUN_NOW, new DateTime());
        self::assertTrue($runNowTransition->isAllowed, 'the hour of a manual fire counts from the last run, not from a skip');
    }

    public function testARowThatNeverFiredGetsBackToNeverFired(): void
    {
        $this->runPurpose->scriptedHasWork = false;
        $schedulesService = $this->buildSchedulesService();
        $schedule = $this->buildDueSchedule(null);

        $schedulesService->claimFireOccurrence($schedule);
        $schedulesService->spawnRunConversationForClaimedSchedule($schedule);

        self::assertNull($schedule->lastFiredAt);
        self::assertStringStartsWith('lastFiredAt back to null where it is ', $schedulesService->recordedClaimAndRefundWrites[1]);
    }

    public function testAUsedUpPotPutsLastFiredAtBackToo(): void
    {
        $this->scheduleBudgetPotsService->fixturePotIsUsedUp = true;
        $schedulesService = $this->buildSchedulesService();
        $schedule = $this->buildDueSchedule(new DateTime(static::FIRED_THE_DAY_BEFORE));

        $schedulesService->claimFireOccurrence($schedule);
        $occurrenceSpawn = $schedulesService->spawnRunConversationForClaimedSchedule($schedule);

        self::assertSame(AIConversationSchedulesService::OCCURRENCE_SKIP_REASON_BUDGET_POT_EXHAUSTED, $occurrenceSpawn->skipReason);
        self::assertSame(static::FIRED_THE_DAY_BEFORE, $schedule->lastFiredAt->format('Y-m-d H:i:s'));
    }

    public function testALaterClaimsStampIsNeverOverwritten(): void
    {
        $this->runPurpose->scriptedHasWork = false;
        $schedulesService = $this->buildSchedulesService();
        $schedulesService->fixtureRowWasStampedByALaterClaim = true;
        $schedule = $this->buildDueSchedule(new DateTime(static::FIRED_THE_DAY_BEFORE));

        $schedulesService->claimFireOccurrence($schedule);
        $claimStamp = $schedule->lastFiredAt->format('Y-m-d H:i:s');
        $schedulesService->spawnRunConversationForClaimedSchedule($schedule);

        self::assertSame($claimStamp, $schedule->lastFiredAt->format('Y-m-d H:i:s'), 'the guarded put-back affected no row: the entity keeps the stamp');
    }

    public function testARefundWithoutAClaimOfThisProcessLeavesLastFiredAtAsItIs(): void
    {
        $schedulesService = $this->buildSchedulesService();
        $schedule = $this->buildDueSchedule(new DateTime(static::FIRED_THE_DAY_BEFORE));

        $schedulesService->refundClaimedOccurrence($schedule, reArmNow: true);

        self::assertSame(['iteration back'], $schedulesService->recordedClaimAndRefundWrites);
        self::assertSame(static::FIRED_THE_DAY_BEFORE, $schedule->lastFiredAt->format('Y-m-d H:i:s'));
    }

    public function testAnEvalScheduleIsNeverAskedForWorkAndAlwaysRuns(): void
    {
        $this->runPurpose->scriptedHasWork = false;
        $schedulesService = $this->buildSchedulesService();
        $schedule = $this->buildDueSchedule(null);
        $schedule->runSettings = new RunSettings();
        $schedule->runSettings->evalRun = true;

        $schedulesService->claimFireOccurrence($schedule);
        $occurrenceSpawn = $schedulesService->spawnRunConversationForClaimedSchedule($schedule);

        self::assertTrue($schedulesService->isEvalSchedule($schedule));
        self::assertNotNull($occurrenceSpawn->runConversation, 'an eval run always runs');
        self::assertSame([], $this->runPurpose->askedScheduleIds);
        self::assertCount(1, $this->agentService->recordedDrives);
    }

    protected function buildSchedulesService(): SchedulesServiceRecordingClaimAndRefundWritesDouble
    {
        $schedulesService = new SchedulesServiceRecordingClaimAndRefundWritesDouble();
        $schedulesService->fixtureAgentSpace = new AgentSpace();
        $schedulesService->fixtureAgentSpace->id = static::AGENT_SPACE_ID;
        return $schedulesService;
    }

    protected function buildDueSchedule(?DateTime $lastFiredAt): AIConversationSchedule
    {
        $schedule = new AIConversationSchedule();
        $schedule->id = static::SCHEDULE_ID;
        $schedule->accountId = static::ACCOUNT_ID;
        $schedule->agentSpaceId = static::AGENT_SPACE_ID;
        $schedule->account = Account::newInstance();
        $schedule->account->id = static::ACCOUNT_ID;
        $schedule->status = AIConversationScheduleStatus::ACTIVE;
        $schedule->task = 'Work through the open requests.';
        $schedule->reportChannel = AIConversationSchedule::REPORT_CHANNEL_CHAT;
        $schedule->schedule = '*/5 * * * *';
        $schedule->nextRunAt = new DateTime();
        $schedule->lastFiredAt = $lastFiredAt;
        return $schedule;
    }
}
