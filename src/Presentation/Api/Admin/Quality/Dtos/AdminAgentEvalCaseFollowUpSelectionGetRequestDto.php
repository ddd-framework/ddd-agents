<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** A run of one stored case again. */
class AdminAgentEvalCaseFollowUpSelectionGetRequestDto extends RequestDto
{
    /** @var int The stored case (`AgentEvalSuiteCase.id`, as the run's case list gives it) */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $evalCaseId;
}
