<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request of an action on one schedule. */
class AdminAgentScheduleIdRequestDto extends RequestDto
{
    /** @var int The id of the schedule */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $scheduleId;
}
