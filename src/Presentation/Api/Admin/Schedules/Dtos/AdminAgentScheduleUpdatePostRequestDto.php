<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;

/** The change of one schedule: only what is sent is changed. */
class AdminAgentScheduleUpdatePostRequestDto extends RequestDto
{
    /** @var int The id of the schedule */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $scheduleId;

    /** @var string|null The new title */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[Length(max: 60)]
    public ?string $title = null;

    /** @var string|null The new task text */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $task = null;

    /** @var string|null The new cron expression of a recurring schedule */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $cronSchedule = null;

    /** @var string|null The new moment of a one-time task that has not run, in the schedule's time zone (`YYYY-MM-DD HH:MM`) */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[Regex(pattern: '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', message: 'runAtLocalTime is a moment in the form YYYY-MM-DD HH:MM.')]
    public ?string $runAtLocalTime = null;
}
