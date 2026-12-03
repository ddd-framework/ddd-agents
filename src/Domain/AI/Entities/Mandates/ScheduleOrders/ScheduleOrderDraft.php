<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates\ScheduleOrders;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * What the owner approves: the schedule's hashed fields and the permission rows of the draft, read from the stored
 * rows ({@see \DDD\Domain\AI\Services\Mandates\AgentScheduleApprovalsService::buildDraftView()}). The approval sends
 * {@see $draftHash} back; it counts only while the stored draft still hashes to it.
 */
class ScheduleOrderDraft extends ValueObject
{
    public ?int $scheduleId = null;

    /** @var string|null The schedule's status (PENDING_APPROVAL, ACTIVE, PAUSED …) */
    public ?string $scheduleStatus = null;

    public ?string $title = null;

    public ?string $task = null;

    public ?string $doneCriteria = null;

    /** @var string|null The cron of a recurring task */
    public ?string $cron = null;

    /** @var DateTime|null The moment of a one-time task */
    public ?DateTime $oneTimeAt = null;

    /** @var bool A one-time task that starts once it is approved */
    public bool $startsOnApproval = false;

    public ?string $timezone = null;

    public ?string $runPurpose = null;

    public ?string $reportChannel = null;

    /** @var int|null The account that owns the schedule — the only one who approves */
    public ?int $ownerAccountId = null;

    /** @var int|null The proposed order row; null = no draft waits */
    public ?int $draftOrderMandateId = null;

    /** @var string|null The hash the approval must send back; null = no draft waits */
    public ?string $draftHash = null;

    /** @var ScheduleOrderDraftPermission[] What the draft allows */
    public array $permissions = [];

    /** @var int|null The order in force; null = none */
    public ?int $activeOrderMandateId = null;

    /** @var DateTime|null When the order in force was approved */
    public ?DateTime $activeOrderApprovedAt = null;

    /** @var bool Whether a draft waits and the schedule may be approved now */
    public bool $isApprovable = false;
}
