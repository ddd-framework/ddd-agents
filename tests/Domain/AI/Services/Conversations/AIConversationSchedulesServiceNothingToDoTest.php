<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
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
 * The pre-check of the run purpose ({@see \DDD\Domain\AI\Entities\Conversations\Purposes\ScheduleRunPurpose::hasWorkForRun()})
 * in the spawn of a claimed occurrence: nothing to do → NOTHING_TO_DO, no conversation (no drive, no model call), the
 * recurring row gets its occurrence back; a one-time row is never asked; a check that throws starts the run; a
 * scope that is not eligible or a used-up pot is told before the purpose is asked.
 */
class AIConversationSchedulesServiceNothingToDoTest extends IntegrationTestCase
{
    protected const int SCHEDULE_ID = 4431;

    protected const int ACCOUNT_ID = 34;

    protected const int AGENT_SPACE_ID = 7;

    protected AutomationEligibilityServiceWithScriptedStateDouble $eligibilityService;

    protected ScheduleBudgetPotsServiceWithScriptedPotDouble $scheduleBudgetPotsService;

    protected AgentServiceRecordingDrivesDouble $agentService;

    protected ScheduleRunPurposeWithScriptedWorkDouble $runPurpose;

    protected function setUp(): void
    {
        parent::setUp();
        $this->eligibilityService = new AutomationEligibilityServiceWithScriptedStateDouble();
        $this->scheduleBudgetPotsService = new ScheduleBudgetPotsServiceWithScriptedPotDouble();
        $this->agentService = new AgentServiceRecordingDrivesDouble();
        $this->runPurpose = new ScheduleRunPurposeWithScriptedWorkDouble();
        $this->replaceService(AgentAutomationEligibilityService::class, $this->eligibilityService);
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

    public function testARecurringOccurrenceWithNothingToDoStartsNoRunAndGetsItsOccurrenceBack(): void
    {
        $this->runPurpose->scriptedHasWork = false;
        $schedulesService = $this->buildSchedulesService();
        $schedule = $this->buildClaimedSchedule(false);

        $occurrenceSpawn = $schedulesService->spawnRunConversationForClaimedSchedule($schedule);

        self::assertNull($occurrenceSpawn->runConversation);
        self::assertSame(AIConversationSchedulesService::OCCURRENCE_SKIP_REASON_NOTHING_TO_DO, $occurrenceSpawn->skipReason);
        self::assertTrue($schedulesService->isSkipReasonOfNothingToDo((string)$occurrenceSpawn->skipReason));
        self::assertSame([], $this->agentService->recordedDrives, 'no conversation, no model call');
        self::assertSame(['refund'], $schedulesService->recordedWrites, 'the claimed iteration is given back, the anchor stays on the next slot');
        self::assertSame(AIConversationScheduleStatus::ACTIVE, $schedule->status);
        self::assertSame([self::SCHEDULE_ID], $this->runPurpose->askedScheduleIds);
    }

    public function testARecurringOccurrenceWithWorkStartsItsRun(): void
    {
        $schedulesService = $this->buildSchedulesService();

        $occurrenceSpawn = $schedulesService->spawnRunConversationForClaimedSchedule($this->buildClaimedSchedule(false));

        self::assertNotNull($occurrenceSpawn->runConversation);
        self::assertNull($occurrenceSpawn->skipReason);
        self::assertCount(1, $this->agentService->recordedDrives);
        self::assertSame([], $schedulesService->recordedWrites);
    }

    public function testACheckThatThrowsStartsTheRun(): void
    {
        $this->runPurpose->scriptedCheckThrows = true;
        $schedulesService = $this->buildSchedulesService();

        $occurrenceSpawn = $schedulesService->spawnRunConversationForClaimedSchedule($this->buildClaimedSchedule(false));

        self::assertNotNull($occurrenceSpawn->runConversation, 'fail open: a broken check never silences a schedule');
        self::assertCount(1, $this->agentService->recordedDrives);
    }

    public function testAOneTimeOccurrenceIsNeverAsked(): void
    {
        $this->runPurpose->scriptedHasWork = false;
        $schedulesService = $this->buildSchedulesService();

        $occurrenceSpawn = $schedulesService->spawnRunConversationForClaimedSchedule($this->buildClaimedSchedule(true));

        self::assertNotNull($occurrenceSpawn->runConversation, 'the single run of a one-time task is its work');
        self::assertSame([], $this->runPurpose->askedScheduleIds);
    }

    public function testAUsedUpPotIsToldBeforeThePurposeIsAsked(): void
    {
        $this->runPurpose->scriptedHasWork = false;
        $this->scheduleBudgetPotsService->fixturePotIsUsedUp = true;
        $schedulesService = $this->buildSchedulesService();

        $occurrenceSpawn = $schedulesService->spawnRunConversationForClaimedSchedule($this->buildClaimedSchedule(false));

        self::assertSame(AIConversationSchedulesService::OCCURRENCE_SKIP_REASON_BUDGET_POT_EXHAUSTED, $occurrenceSpawn->skipReason);
        self::assertSame([], $this->runPurpose->askedScheduleIds);
    }

    protected function buildSchedulesService(): SchedulesServiceRecordingOccurrenceWritesDouble
    {
        $schedulesService = new SchedulesServiceRecordingOccurrenceWritesDouble();
        $schedulesService->fixtureAgentSpace = new AgentSpace();
        $schedulesService->fixtureAgentSpace->id = static::AGENT_SPACE_ID;
        return $schedulesService;
    }

    protected function buildClaimedSchedule(bool $oneTime): AIConversationSchedule
    {
        $schedule = new AIConversationSchedule();
        $schedule->id = static::SCHEDULE_ID;
        $schedule->accountId = static::ACCOUNT_ID;
        $schedule->agentSpaceId = static::AGENT_SPACE_ID;
        $schedule->account = Account::newInstance();
        $schedule->account->id = static::ACCOUNT_ID;
        $schedule->task = 'Work through the open requests.';
        $schedule->reportChannel = AIConversationSchedule::REPORT_CHANNEL_CHAT;
        if ($oneTime) {
            $schedule->oneTimeAt = new DateTime('2026-10-01 09:00:00');
        } else {
            $schedule->schedule = '0 7 * * 1';
        }
        return $schedule;
    }
}
