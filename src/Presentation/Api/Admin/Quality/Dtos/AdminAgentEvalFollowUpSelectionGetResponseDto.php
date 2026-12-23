<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The selection of a follow-up run, ready for an estimate and a start (`followUpOfEvalRunId`). */
class AdminAgentEvalFollowUpSelectionGetResponseDto extends RestResponseDto
{
    /** @var string REST, REPEAT or CASE */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $kind = 'REST';

    /** @var AgentEvalRunSelection The selection */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentEvalRunSelection $selection;

    /** @var int|null How many case runs it names exactly; null for a selection by filters (a REPEAT of an admin run) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $caseRunCount = null;

    /** @var int|null The run it follows (send it as `followUpOfEvalRunId` when starting) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $followUpOfEvalRunId = null;
}
