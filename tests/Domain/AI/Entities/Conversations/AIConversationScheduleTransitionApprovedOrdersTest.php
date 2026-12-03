<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations;

use DDD\Domain\AI\Entities\Conversations\Eligibility\AgentAutomationEligibility;
use DDD\Domain\AI\Entities\Conversations\Eligibility\AgentAutomationStateReason;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleTransition;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The transitions of the approved orders (plan agent-approvals/01, section 1): the status PENDING_APPROVAL is live
 * (edited, cancelled, deleted, expired) and never fires; APPROVE takes it to ACTIVE; REQUIRE_APPROVAL takes an ACTIVE row
 * back to it; a managed row without an order does not resume and is not re-armed by the sweep; a row with an approved
 * order is archived, never removed. Legacy rows (not managed) answer as before.
 */
class AIConversationScheduleTransitionApprovedOrdersTest extends UnitTestCase
{
    protected const string NOW = '2030-01-01 12:00:00';

    public function testAPendingRowWaitsForTheApprovalAndNeverFires(): void
    {
        $pendingRecurring = static::buildSchedule(false, AIConversationScheduleStatus::PENDING_APPROVAL);

        self::assertSame('allowed → ACTIVE, fire anchor re-armed', static::describe($pendingRecurring, AIConversationScheduleTransition::OPERATION_APPROVE));
        self::assertSame('refused: STATUS', static::describe($pendingRecurring, AIConversationScheduleTransition::OPERATION_RUN_NOW), 'no fire by hand before the approval');
        self::assertSame('refused: STATUS', static::describe($pendingRecurring, AIConversationScheduleTransition::OPERATION_PAUSE));
        self::assertSame('refused: STATUS', static::describe($pendingRecurring, AIConversationScheduleTransition::OPERATION_RESUME));
        self::assertSame('allowed', static::describe($pendingRecurring, AIConversationScheduleTransition::OPERATION_EDIT), 'editable, the anchor is armed by the approval');
        self::assertSame('allowed → CANCELLED', static::describe($pendingRecurring, AIConversationScheduleTransition::OPERATION_CANCEL));
        self::assertSame('allowed (HARD_DELETE)', static::describe($pendingRecurring, AIConversationScheduleTransition::OPERATION_DELETE), 'a draft without approval evidence goes');
        self::assertSame('allowed', static::describe($pendingRecurring, AIConversationScheduleTransition::OPERATION_REQUIRE_APPROVAL));
        self::assertContains(AIConversationScheduleStatus::PENDING_APPROVAL, AIConversationScheduleTransition::LIVE_STATUSES);
    }

    public function testAOneTimeDraftWhoseMomentPassedExpiresAndIsNeverApprovedIntoALateRun(): void
    {
        $pendingOneTimePast = static::buildSchedule(true, AIConversationScheduleStatus::PENDING_APPROVAL);
        $pendingOneTimePast->oneTimeAt = new DateTime('2029-12-31 12:00:00');
        $pendingOneTimeAhead = static::buildSchedule(true, AIConversationScheduleStatus::PENDING_APPROVAL);

        self::assertSame('refused: ONE_TIME_MOMENT_PASSED', static::describe($pendingOneTimePast, AIConversationScheduleTransition::OPERATION_APPROVE));
        self::assertSame('allowed → EXPIRED', static::describe($pendingOneTimePast, AIConversationScheduleTransition::OPERATION_EXPIRE));
        self::assertSame('refused: NOT_EXPIRED', static::describe($pendingOneTimeAhead, AIConversationScheduleTransition::OPERATION_EXPIRE));
    }

    public function testATaskThatStartsOnApprovalHasNoMomentOfItsOwn(): void
    {
        $startsOnApproval = static::buildSchedule(true, AIConversationScheduleStatus::PENDING_APPROVAL);
        $startsOnApproval->oneTimeAt = new DateTime('2029-12-31 12:00:00');
        $startsOnApproval->runSettings = RunSettings::newInstance();
        $startsOnApproval->runSettings->startsOnApproval = true;

        self::assertSame('allowed → ACTIVE, fire anchor re-armed', static::describe($startsOnApproval, AIConversationScheduleTransition::OPERATION_APPROVE));
        self::assertSame('refused: NOT_EXPIRED', static::describe($startsOnApproval, AIConversationScheduleTransition::OPERATION_EXPIRE));
    }

    public function testTheEndOfAnOrderTakesAnActiveRowBackAndLeavesAPausedOnePaused(): void
    {
        self::assertSame('allowed → PENDING_APPROVAL', static::describe(static::buildSchedule(false, AIConversationScheduleStatus::ACTIVE), AIConversationScheduleTransition::OPERATION_REQUIRE_APPROVAL));
        self::assertSame('allowed', static::describe(static::buildSchedule(false, AIConversationScheduleStatus::PAUSED), AIConversationScheduleTransition::OPERATION_REQUIRE_APPROVAL));
        self::assertSame('refused: STATUS', static::describe(static::buildSchedule(false, AIConversationScheduleStatus::DONE), AIConversationScheduleTransition::OPERATION_REQUIRE_APPROVAL));
    }

    public function testAManagedRowWithoutAnOrderDoesNotResumeAndALegacyRowResumesAsBefore(): void
    {
        $managedWithoutOrder = static::buildSchedule(false, AIConversationScheduleStatus::PAUSED);
        $managedWithoutOrder->requiresApprovedOrder = true;
        $managedWithoutOrder->hasActiveApprovedOrder = false;
        $managedWithOrder = static::buildSchedule(false, AIConversationScheduleStatus::PAUSED);
        $managedWithOrder->requiresApprovedOrder = true;
        $managedWithOrder->hasActiveApprovedOrder = true;
        $legacy = static::buildSchedule(false, AIConversationScheduleStatus::PAUSED);

        self::assertSame('refused: NO_APPROVED_ORDER', static::describe($managedWithoutOrder, AIConversationScheduleTransition::OPERATION_RESUME));
        self::assertSame('allowed → ACTIVE, fire anchor re-armed', static::describe($managedWithOrder, AIConversationScheduleTransition::OPERATION_RESUME));
        self::assertSame('allowed → ACTIVE, fire anchor re-armed', static::describe($legacy, AIConversationScheduleTransition::OPERATION_RESUME), 'legacy: as before the orders');
    }

    public function testAScheduleWithApprovalEvidenceIsArchivedNeverRemoved(): void
    {
        $neverRanWithEvidence = static::buildSchedule(false, AIConversationScheduleStatus::ACTIVE);
        $neverRanWithEvidence->requiresApprovedOrder = true;
        $neverRanWithEvidence->hasOrderApprovalEvidence = true;
        $pendingWithEvidence = static::buildSchedule(true, AIConversationScheduleStatus::PENDING_APPROVAL);
        $pendingWithEvidence->hasOrderApprovalEvidence = true;
        $neverRanWithoutEvidence = static::buildSchedule(false, AIConversationScheduleStatus::ACTIVE);

        self::assertSame('allowed → ARCHIVED (ARCHIVE)', static::describe($neverRanWithEvidence, AIConversationScheduleTransition::OPERATION_DELETE));
        self::assertSame('allowed → ARCHIVED (ARCHIVE)', static::describe($pendingWithEvidence, AIConversationScheduleTransition::OPERATION_DELETE));
        self::assertSame('allowed (HARD_DELETE)', static::describe($neverRanWithoutEvidence, AIConversationScheduleTransition::OPERATION_DELETE), 'legacy: as before');
    }

    public function testTheSweepNeverReArmsAManagedRowWithoutAnOrderAndClosesADraftOfAnEndedScope(): void
    {
        $now = new DateTime(static::NOW);
        $eligibleAgain = AgentAutomationEligibility::eligible();
        $platformPausedWithoutOrder = static::buildSchedule(false, AIConversationScheduleStatus::PAUSED);
        $platformPausedWithoutOrder->stateReason = AgentAutomationStateReason::ACCOUNT_SUSPENDED;
        $platformPausedWithoutOrder->requiresApprovedOrder = true;
        $platformPausedWithoutOrder->hasActiveApprovedOrder = false;
        $endedScope = AgentAutomationEligibility::eligible();
        $endedScope->state = AgentAutomationEligibility::STATE_ENDED;
        $pending = static::buildSchedule(false, AIConversationScheduleStatus::PENDING_APPROVAL);

        $reArm = $platformPausedWithoutOrder->buildTransitionTo(AIConversationScheduleTransition::OPERATION_STATE_SWEEP, $now, $eligibleAgain);
        self::assertSame(AIConversationScheduleStatus::PENDING_APPROVAL, $reArm->targetStatus);
        self::assertFalse($reArm->reArmsFireAnchor);
        $closeDraft = $pending->buildTransitionTo(AIConversationScheduleTransition::OPERATION_STATE_SWEEP, $now, $endedScope);
        self::assertSame(AIConversationScheduleStatus::CANCELLED, $closeDraft->targetStatus);
        self::assertSame('refused: STATE_SWEEP_LEAVES_ROW', static::describeTransition($pending->buildTransitionTo(AIConversationScheduleTransition::OPERATION_STATE_SWEEP, $now, $eligibleAgain)));
    }

    protected static function buildSchedule(bool $isOneTime, string $status): AIConversationSchedule
    {
        $schedule = new AIConversationSchedule();
        $schedule->status = $status;
        if ($isOneTime) {
            $schedule->maxIterations = 1;
            $schedule->oneTimeAt = new DateTime('2030-01-02 12:00:00');
        } else {
            $schedule->schedule = '0 7 * * 1';
        }
        return $schedule;
    }

    protected static function describe(AIConversationSchedule $schedule, string $operation): string
    {
        return static::describeTransition($schedule->buildTransitionTo($operation, new DateTime(static::NOW)));
    }

    protected static function describeTransition(AIConversationScheduleTransition $transition): string
    {
        $description = $transition->isAllowed ? 'allowed' : 'refused: ' . $transition->refusalReason;
        if ($transition->targetStatus !== null) {
            $description .= ' → ' . $transition->targetStatus;
        }
        if ($transition->deleteAction !== null) {
            $description .= ' (' . $transition->deleteAction . ')';
        }
        if ($transition->reArmsFireAnchor) {
            $description .= ', fire anchor re-armed';
        }
        return $description;
    }
}
