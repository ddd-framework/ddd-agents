<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityEvalRunSummary;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCases;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** One recorded evaluation run and a page of its cases in the order they were recorded. */
class AdminAgentQualityEvalRunGetResponseDto extends RestResponseDto
{
    /** @var AgentQualityEvalRunSummary The run */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentQualityEvalRunSummary $evalRun;

    /** @var AgentEvalSuiteCases The cases of the page: id, suite, fixture, model, verdict, findings, durations, calls and cost of each */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentEvalSuiteCases $cases;

    /** @var int How many cases of the run match the verdict filter, over every page */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $caseCount = 0;
}
