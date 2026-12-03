<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Domain\AI\Entities\Conversations\Schedules\AgentScheduleRunPurposeOption;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The ways the runs of a task may work that the signed-in account may choose, the default (`Schedule.Run`) first. */
class AdminAgentScheduleRunPurposesGetResponseDto extends RestResponseDto
{
    /** @var AgentScheduleRunPurposeOption[] Each run purpose with the permissions it proposes for the task's order */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $runPurposes = [];
}
