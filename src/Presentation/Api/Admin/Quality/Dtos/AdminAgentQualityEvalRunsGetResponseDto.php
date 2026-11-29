<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityEvalRunSummaries;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** One page of the recorded evaluation runs, the newest first. */
class AdminAgentQualityEvalRunsGetResponseDto extends RestResponseDto
{
    /** @var AgentQualityEvalRunSummaries The runs */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentQualityEvalRunSummaries $evalRuns;
}
