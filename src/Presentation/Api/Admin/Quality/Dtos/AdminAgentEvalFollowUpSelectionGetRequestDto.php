<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The follow-up of a run: its rest (REST) or a repeat (REPEAT). */
class AdminAgentEvalFollowUpSelectionGetRequestDto extends RequestDto
{
    /** @var int The run to follow up */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $evalRunId;

    /** @var string REST (the case runs it did not run) or REPEAT (its selection again) */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $kind = 'REST';
}
