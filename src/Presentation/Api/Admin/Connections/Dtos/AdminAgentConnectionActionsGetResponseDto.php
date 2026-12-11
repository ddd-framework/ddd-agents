<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionActions;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionActionsGetResponseDto extends RestResponseDto
{
    /** @var AgentConnectionActions One page of what the agent did with the account, newest first */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionActions $actions;

    /** @var int How many actions the account has in all */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $totalCount = 0;
}
