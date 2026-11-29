<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleRunSummaries;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** One page of the runs of a schedule, newest first. */
class AdminAgentScheduleRunsGetResponseDto extends RestResponseDto
{
    /** @var AIConversationScheduleRunSummaries The runs */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AIConversationScheduleRunSummaries $runs;
}
