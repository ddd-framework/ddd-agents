<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request for one page of the runs of a schedule. */
class AdminAgentScheduleRunsGetRequestDto extends RequestDto
{
    /** @var int The id of the schedule */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $scheduleId;

    /** @var int|null How many runs the page holds (default 20, at most 50) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $limit = null;

    /** @var int|null Only runs older than this run conversation (the last id of the page before) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $beforeConversationId = null;
}
