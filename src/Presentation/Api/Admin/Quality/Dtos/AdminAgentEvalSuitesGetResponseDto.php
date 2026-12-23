<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEnvironment;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalSuiteCatalogEntries;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** What an operator can select and what this environment allows: the suites with their cases, the facts, the active run. */
class AdminAgentEvalSuitesGetResponseDto extends RestResponseDto
{
    /** @var AgentEvalSuiteCatalogEntries The suites with their cases */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentEvalSuiteCatalogEntries $suites;

    /** @var AgentEvalRunEnvironment The facts of this environment (stage, usage log, write refusal, processes, presets) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentEvalRunEnvironment $environment;

    /** @var AgentEvalSuiteRun|null The run that holds the slot now; null when none runs */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentEvalSuiteRun $activeRun = null;
}
