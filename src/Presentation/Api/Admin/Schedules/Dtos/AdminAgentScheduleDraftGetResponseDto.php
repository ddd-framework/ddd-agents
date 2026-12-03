<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderDraft;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** What the approval of a scheduled task shows, read from the stored rows. */
class AdminAgentScheduleDraftGetResponseDto extends RestResponseDto
{
    /** @var ScheduleOrderDraft|null The schedule's hashed fields, the waiting draft and the order in force */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?ScheduleOrderDraft $draft = null;
}
