<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimate;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The estimate of a selection: cost by part, range, wall time, skipped write cases, cap presets, blockers. */
class AdminAgentEvalEstimatePostResponseDto extends RestResponseDto
{
    /** @var AgentEvalRunSelection The selection as estimated (normalized: trimmed, without duplicates) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentEvalRunSelection $selection;

    /** @var AgentEvalRunEstimate The estimate; confirm its `costInUSD` when starting the run */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentEvalRunEstimate $estimate;
}
