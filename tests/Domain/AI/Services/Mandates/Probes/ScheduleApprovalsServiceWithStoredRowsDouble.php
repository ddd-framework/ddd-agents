<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleTransition;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandates;
use DDD\Domain\AI\Services\Mandates\AgentScheduleApprovalsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\NotFoundException;

/**
 * The approvals service over rows held in memory: the order rows per schedule, the permission rows per order, the
 * schedules by id. Every write is recorded instead of stored (a draft is kept as the waiting draft).
 */
class ScheduleApprovalsServiceWithStoredRowsDouble extends AgentScheduleApprovalsService
{
    /** @var AgentMandate[] the ACTIVE order row per schedule id */
    public array $activeOrderByScheduleId = [];

    /** @var AgentMandate[] the PROPOSED order row per schedule id */
    public array $proposedOrderByScheduleId = [];

    /** @var array<int, AgentMandate[]> the permission rows per order id (every status) */
    public array $permissionRowsByOrderId = [];

    /** @var AIConversationSchedule[] by id */
    public array $schedulesById = [];

    /** @var bool What {@see hasApprovalEvidence()} answers */
    public bool $fixtureHasApprovalEvidence = false;

    /** @var string[] every write, in order */
    public array $recordedWrites = [];

    /** @var bool Whether the compare-and-set of an approval wins (false: another approval or a new draft won the race) */
    public bool $fixtureCompareAndSetWins = true;

    protected int $nextRowId = 9000;

    public function findActiveOrderOfSchedule(int $scheduleId): ?AgentMandate
    {
        return $this->activeOrderByScheduleId[$scheduleId] ?? null;
    }

    public function findProposedOrderOfSchedule(int $scheduleId): ?AgentMandate
    {
        return $this->proposedOrderByScheduleId[$scheduleId] ?? null;
    }

    public function findPermissionRowsOfOrder(int $orderMandateId, string $status): AgentMandates
    {
        $agentMandates = AgentMandates::newInstance();
        foreach ($this->permissionRowsByOrderId[$orderMandateId] ?? [] as $permissionRow) {
            if ($permissionRow->status === $status) {
                $agentMandates->add($permissionRow);
            }
        }
        return $agentMandates;
    }

    public function hasApprovalEvidence(int $scheduleId): bool
    {
        return $this->fixtureHasApprovalEvidence;
    }

    public function writeDraft(AIConversationSchedule $schedule, array $proposedConstraints, ?AgentToolCallProvenance $callProvenance = null): AgentMandate
    {
        $orderRow = $this->buildScheduleRow($schedule, AgentMandate::ACTION_SCHEDULED_ORDER, $callProvenance);
        $orderRow->id = $this->nextRowId++;
        $orderRow->draftHash = $this->computeDraftHash($schedule, $proposedConstraints);
        $this->proposedOrderByScheduleId[(int)$schedule->id] = $orderRow;
        $this->permissionRowsByOrderId[(int)$orderRow->id] = [];
        foreach ($proposedConstraints as $agentMandateConstraints) {
            $permissionRow = $this->buildScheduleRow($schedule, (string)$agentMandateConstraints::ACTION_CLASS, $callProvenance);
            $permissionRow->id = $this->nextRowId++;
            $permissionRow->orderMandateId = (int)$orderRow->id;
            $permissionRow->constraints = $agentMandateConstraints;
            $this->permissionRowsByOrderId[(int)$orderRow->id][] = $permissionRow;
        }
        $this->recordedWrites[] = 'writeDraft:' . count($proposedConstraints);
        return $orderRow;
    }

    public function requireApprovalOfSchedule(AIConversationSchedule $schedule): void
    {
        $this->recordedWrites[] = 'requireApproval';
        parent::requireApprovalOfSchedule($schedule);
    }

    public function deleteProposedRowsOfSchedule(int $scheduleId): void
    {
        $this->recordedWrites[] = 'deleteProposedRows';
        unset($this->proposedOrderByScheduleId[$scheduleId]);
    }

    protected function endOrderRows(int $orderMandateId, string $endStatus, ?int $supersededByMandateId): void
    {
        $this->recordedWrites[] = 'endOrder:' . $orderMandateId . ':' . $endStatus;
        foreach ($this->activeOrderByScheduleId as $scheduleId => $activeOrder) {
            if ((int)$activeOrder->id === $orderMandateId) {
                $activeOrder->status = $endStatus;
                unset($this->activeOrderByScheduleId[$scheduleId]);
            }
        }
        foreach ($this->permissionRowsByOrderId[$orderMandateId] ?? [] as $permissionRow) {
            if ($permissionRow->status === AgentMandate::STATUS_ACTIVE) {
                $permissionRow->status = $endStatus;
            }
        }
    }

    /** The approval's writes in memory: the draft's rows ACTIVE, the previous order SUPERSEDED, the schedule's side as the real one. */
    protected function commitApproval(
        AIConversationSchedule $schedule,
        AgentMandate $proposedOrder,
        ?AgentMandate $previousOrder,
        string $draftHash,
        string $grantSource,
        int $grantedByAccountId,
        AIConversationScheduleTransition $approveTransition,
        DateTime $now
    ): bool {
        if (!$this->fixtureCompareAndSetWins || $proposedOrder->draftHash !== $draftHash) {
            $this->recordedWrites[] = 'compareAndSetLost';
            return false;
        }
        $this->recordedWrites[] = 'approve:' . $proposedOrder->id . ':' . $grantSource . ':' . $grantedByAccountId;
        if ($previousOrder !== null) {
            $this->endOrderRows((int)$previousOrder->id, AgentMandate::STATUS_SUPERSEDED, (int)$proposedOrder->id);
        }
        $proposedOrder->status = AgentMandate::STATUS_ACTIVE;
        $proposedOrder->grantSource = $grantSource;
        $proposedOrder->grantedByAccountId = $grantedByAccountId;
        foreach ($this->permissionRowsByOrderId[(int)$proposedOrder->id] ?? [] as $permissionRow) {
            $permissionRow->status = AgentMandate::STATUS_ACTIVE;
        }
        unset($this->proposedOrderByScheduleId[(int)$schedule->id]);
        $this->activeOrderByScheduleId[(int)$schedule->id] = $proposedOrder;
        $schedule->requiresApprovedOrder = true;
        if ($approveTransition->targetStatus !== null) {
            $schedule->status = $approveTransition->targetStatus;
        }
        $proposedOrder->approvedContentHash = $schedule->computeOrderContentHash();
        return true;
    }

    public function findScheduleWithoutEntityRights(int $scheduleId): AIConversationSchedule
    {
        if (!isset($this->schedulesById[$scheduleId])) {
            throw new NotFoundException('Scheduled task ' . $scheduleId . ' not found.');
        }
        return $this->schedulesById[$scheduleId];
    }

    protected function findScheduleOrNullWithoutEntityRights(int $scheduleId): ?AIConversationSchedule
    {
        return $this->schedulesById[$scheduleId] ?? null;
    }

    protected function getSchedulesService(): \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService
    {
        return new SchedulesServiceRecordingStatusDouble();
    }
}
