<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The selection an operator wants an estimate of. */
class AdminAgentEvalEstimatePostRequestDto extends RequestDto
{
    /** @var AgentEvalRunSelection What to run: suites, models, flavors, case ids, skill, harness models, or exact case runs */
    #[Parameter(in: Parameter::BODY, required: true)]
    public AgentEvalRunSelection $selection;
}
