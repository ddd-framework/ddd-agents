<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Domain\AI\Entities\Conversations\Schedules\AgentScheduleListItem;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The answer of every action on a schedule: the schedule as it is now. */
class AdminAgentScheduleActionPostResponseDto extends RestResponseDto
{
    /** @var AgentScheduleListItem|null The schedule after the action; null when a delete removed or archived it */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentScheduleListItem $item = null;

    /** @var string|null What a delete did: `HARD_DELETE`, `ARCHIVE` or `KEEP_HISTORY`; null for every other action */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $actionTaken = null;

    /** @var int|null The conversation of the run a "run now" started; null for every other action, and when the occurrence was claimed meanwhile */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $runConversationId = null;
}
