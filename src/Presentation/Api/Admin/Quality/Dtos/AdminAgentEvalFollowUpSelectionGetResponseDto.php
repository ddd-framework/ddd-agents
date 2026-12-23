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

    /**
     * @var string|null Why the selection names no case run: `nothing_left` (REST: every case run ran), `no_cases` (the
     * run stored none), `cases_without_suite` (no stored case run could be given a suite and a flavor); null when it
     * names case runs
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $emptyReasonCode = null;

    /** @var string|null The sentence of `emptyReasonCode` for the operator; null when the selection names case runs */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $emptyReason = null;

    /** @var int|null The run it follows (send it as `followUpOfEvalRunId` when starting) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $followUpOfEvalRunId = null;
}
