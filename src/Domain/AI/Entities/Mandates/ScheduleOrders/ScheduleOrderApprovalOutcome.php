<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates\ScheduleOrders;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The answer of {@see \DDD\Domain\AI\Services\Mandates\AgentScheduleApprovalsService::approveDraft()}: approved (the
 * order in force), or refused with the reason and the CURRENT draft, so the screen shows what would be approved now.
 */
class ScheduleOrderApprovalOutcome extends ValueObject
{
    public const string REFUSAL_DRAFT_CHANGED = 'DRAFT_CHANGED';

    public const string REFUSAL_NO_DRAFT = 'NO_DRAFT';

    public const string REFUSAL_STATUS = 'STATUS';

    public bool $approved = false;

    /** @var string|null Why it was refused */
    public ?string $refusalReason = null;

    /** @var string|null The refusal in plain words */
    public ?string $refusalText = null;

    /** @var int|null The order in force after the approval */
    public ?int $orderMandateId = null;

    /** @var ScheduleOrderDraft|null The draft as it stands now */
    public ?ScheduleOrderDraft $draft = null;

    public static function approvedWith(int $orderMandateId, ScheduleOrderDraft $scheduleOrderDraft): static
    {
        $outcome = new static();
        $outcome->approved = true;
        $outcome->orderMandateId = $orderMandateId;
        $outcome->draft = $scheduleOrderDraft;
        return $outcome;
    }

    public static function refused(string $refusalReason, string $refusalText, ?ScheduleOrderDraft $scheduleOrderDraft): static
    {
        $outcome = new static();
        $outcome->refusalReason = $refusalReason;
        $outcome->refusalText = $refusalText;
        $outcome->draft = $scheduleOrderDraft;
        return $outcome;
    }
}
