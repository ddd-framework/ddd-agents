<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The start of an eval run: the selection, the cap and the estimate the operator confirmed. */
class AdminAgentEvalRunPostRequestDto extends RequestDto
{
    /** @var AgentEvalRunSelection What to run */
    #[Parameter(in: Parameter::BODY, required: true)]
    public AgentEvalRunSelection $selection;

    /** @var float|null The cost cap in USD; must cover the estimate (`cap_missing`, `cap_below_estimate`) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?float $maxCostInUSD = null;

    /** @var float|null The estimate (`costInUSD`) the operator saw; a fresh one that differs too much answers `estimate_changed` */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?float $confirmedEstimatedCostInUSD = null;

    /** @var int|null The run this one follows (the rest of it, a repeat, one of its cases) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $followUpOfEvalRunId = null;
}
