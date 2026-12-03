<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\AgentMandatesServiceScheduleStepTest;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes\ScheduleApprovalsServiceWithStoredRowsDouble;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Every final status of a managed schedule ends its approved order, whichever writer sets it: the owner's or the
 * platform's status change ({@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::transitionStatus()}),
 * the state sweep's CANCELLED for an ended space ({@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::transitionStatusForAutomationState()})
 * and the archive of a delete; a pause keeps the order.
 */
class ClosedScheduleEndsItsOrderTest extends UnitTestCase
{
    protected const int SCHEDULE_ID = 501;

    protected const int ORDER_ID = 700;

    protected ScheduleApprovalsServiceWithStoredRowsDouble $approvalsService;

    protected SchedulesServiceWithApprovalsDouble $schedulesService;

    protected PartialWriteRecordingScheduleDouble $schedule;

    protected AgentMandate $orderRow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->approvalsService = new ScheduleApprovalsServiceWithStoredRowsDouble();
        $this->schedulesService = new SchedulesServiceWithApprovalsDouble($this->approvalsService);
        $managedSchedule = AgentMandatesServiceScheduleStepTest::buildManagedSchedule();
        $this->schedule = new PartialWriteRecordingScheduleDouble();
        foreach (['id', 'accountId', 'task', 'schedule', 'timezone', 'requiresApprovedOrder', 'nextRunAt', 'iterationsUsed'] as $propertyName) {
            if (isset($managedSchedule->$propertyName)) {
                $this->schedule->$propertyName = $managedSchedule->$propertyName;
            }
        }
        $this->schedule->status = AIConversationScheduleStatus::ACTIVE;
        $this->orderRow = AgentMandatesServiceScheduleStepTest::buildOrderRow(self::ORDER_ID, $this->schedule);
        $this->approvalsService->activeOrderByScheduleId[self::SCHEDULE_ID] = $this->orderRow;
    }

    public function testACancelEndsTheOrder(): void
    {
        $this->schedulesService->transitionStatus($this->schedule, AIConversationScheduleStatus::CANCELLED);

        self::assertSame(AgentMandate::STATUS_EXPIRED, $this->orderRow->status);
        self::assertContains('endOrder:' . self::ORDER_ID . ':' . AgentMandate::STATUS_EXPIRED, $this->approvalsService->recordedWrites);
    }

    public function testTheCancelOfAnEndedSpaceEndsTheOrder(): void
    {
        $this->schedulesService->transitionStatusForAutomationState($this->schedule, AIConversationScheduleStatus::CANCELLED, 'AGENT_SPACE_ENDED');

        self::assertSame(AgentMandate::STATUS_EXPIRED, $this->orderRow->status);
    }

    public function testTheArchiveOfADeleteEndsTheOrder(): void
    {
        $this->approvalsService->fixtureHasApprovalEvidence = true;

        $deleteAction = $this->schedulesService->deleteScheduleFollowingArchivePolicy($this->schedule);

        self::assertSame(AIConversationSchedule::DELETE_ACTION_ARCHIVE, $deleteAction);
        self::assertSame(AIConversationScheduleStatus::ARCHIVED, $this->schedule->status);
        self::assertSame(AgentMandate::STATUS_EXPIRED, $this->orderRow->status);
    }

    public function testAPauseKeepsTheOrder(): void
    {
        $this->schedulesService->transitionStatus($this->schedule, AIConversationScheduleStatus::PAUSED);

        self::assertSame(AgentMandate::STATUS_ACTIVE, $this->orderRow->status);
        self::assertSame([], $this->approvalsService->recordedWrites);
    }
}
