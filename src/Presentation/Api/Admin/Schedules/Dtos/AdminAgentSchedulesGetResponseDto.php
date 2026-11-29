<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Domain\AI\Entities\Conversations\Schedules\AgentScheduleListItems;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The schedules of the account — or, in the scope `all`, of every account — newest first. */
class AdminAgentSchedulesGetResponseDto extends RestResponseDto
{
    /** @var AgentScheduleListItems The schedules with their place, newest run and the actions allowed now */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentScheduleListItems $items;

    /** @var string Whose schedules the list holds: `own` (the signed-in account's) or `all` (every account's, each row with its owner) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $scope = 'own';
}
