<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The run that holds the run slot of this stage now, after the reaper; none when the slot is free. */
class AdminAgentEvalActiveRunGetResponseDto extends RestResponseDto
{
    /** @var AgentEvalSuiteRun|null The active run (PREPARING, RUNNING or STOPPING); null when none runs */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentEvalSuiteRun $evalRun = null;
}
