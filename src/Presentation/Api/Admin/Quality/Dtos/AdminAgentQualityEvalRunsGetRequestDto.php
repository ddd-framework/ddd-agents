<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request for one page of the recorded evaluation runs. */
class AdminAgentQualityEvalRunsGetRequestDto extends RequestDto
{
    /** @var int|null How many runs the page holds (default 20, at most 200) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $limit = null;

    /** @var int|null How many of the newest runs to skip */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $offset = null;
}
