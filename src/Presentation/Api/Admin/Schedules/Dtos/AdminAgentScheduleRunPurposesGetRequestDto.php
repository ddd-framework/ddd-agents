<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request for the run purposes the owner's form offers: for a new task, or for one stored task. */
class AdminAgentScheduleRunPurposesGetRequestDto extends RequestDto
{
    /** @var int|null The task whose change the form shows (its space and owner decide); omitted = a new task of the signed-in account */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $scheduleId = null;
}
