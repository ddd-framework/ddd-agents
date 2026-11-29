<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\ControlPanel\Dtos;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeters;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The budget meters of the current period (read-only). */
class AdminAgentBudgetsGetResponseDto extends RestResponseDto
{
    /** @var AgentBudgetMeters The meters with their caps where known */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentBudgetMeters $budgets;
}
