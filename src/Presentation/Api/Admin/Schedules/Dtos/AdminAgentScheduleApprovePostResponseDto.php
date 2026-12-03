<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderDraft;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The answer of an approval: approved, or refused with the draft as it stands now. */
class AdminAgentScheduleApprovePostResponseDto extends RestResponseDto
{
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $approved = false;

    /** @var string|null `DRAFT_CHANGED`, `NO_DRAFT` or `STATUS` when refused */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $refusalReason = null;

    /** @var string|null The refusal in plain words */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $refusalText = null;

    /** @var int|null The order in force after the approval */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $orderMandateId = null;

    /** @var ScheduleOrderDraft|null The draft as it stands now */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?ScheduleOrderDraft $draft = null;
}
