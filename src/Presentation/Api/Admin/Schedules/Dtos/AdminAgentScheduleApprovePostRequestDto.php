<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\NotNull;

/** The owner's approval of the draft the screen showed. */
class AdminAgentScheduleApprovePostRequestDto extends RequestDto
{
    /** @var int The id of the schedule */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $scheduleId;

    /** @var string|null The draft hash the screen was given (widget or draft read) */
    #[Parameter(in: Parameter::BODY, required: true)]
    #[NotNull]
    public ?string $draftHash = null;
}
