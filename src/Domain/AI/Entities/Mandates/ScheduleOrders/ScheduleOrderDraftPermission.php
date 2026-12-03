<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates\ScheduleOrders;

use DDD\Domain\Base\Entities\ValueObject;

/** One permission of an order as the approval shows it: rendered from the stored row, never from model text. */
class ScheduleOrderDraftPermission extends ValueObject
{
    /** @var int|null The stored row */
    public ?int $mandateId = null;

    /** @var string|null Its action class */
    public ?string $actionClass = null;

    /** @var string|null What it allows, in the owner's terms */
    public ?string $description = null;

    /** @var int|null The connection it is bound to */
    public ?int $agentConnectionId = null;

    /** @var bool Whether it reaches recipients outside the team (shown as a warning) */
    public bool $containsExternalRecipients = false;
}
