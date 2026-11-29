<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request for one recorded evaluation run with a page of its cases. */
class AdminAgentQualityEvalRunGetRequestDto extends RequestDto
{
    /** @var int The id of the recorded run */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $evalRunId;

    /** @var string|null Only cases with one of these verdicts, comma-separated (`PASS`, `FAIL`, `ERROR`, `NOT_APPLICABLE`, `EXPECTED_FAIL`); omitted = every case */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $verdicts = null;

    /** @var int|null How many cases the page holds (default 200, at most 500) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $top = null;

    /** @var int|null How many cases to skip */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $skip = null;
}
