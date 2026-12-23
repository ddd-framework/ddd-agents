<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** One eval run as stored now: state, end reason, starter, cap, estimate, progress, counts and cost by part. */
class AdminAgentEvalRunResponseDto extends RestResponseDto
{
    /** @var AgentEvalSuiteRun The run */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentEvalSuiteRun $evalRun;
}
