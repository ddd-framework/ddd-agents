<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityEvalCaseDraft;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The draft of an evaluation case made from a stored turn. Nothing was written: the JSON is for a person to keep. */
class AdminAgentQualityEvalCasePostResponseDto extends RestResponseDto
{
    /** @var AgentQualityEvalCaseDraft The draft: its parts, the case as JSON and a fixture file with the case as JSON */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentQualityEvalCaseDraft $evalCase;
}
