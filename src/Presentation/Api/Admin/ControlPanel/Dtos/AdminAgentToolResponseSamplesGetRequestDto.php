<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\ControlPanel\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request for the largest responses of one tool in a range. */
class AdminAgentToolResponseSamplesGetRequestDto extends RequestDto
{
    /** @var string The tool whose responses are listed */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $toolName = '';

    /** @var string|null The first day of the range (`YYYY-MM-DD`, inclusive); omitted = 30 days up to `to` */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $from = null;

    /** @var string|null The last day of the range (`YYYY-MM-DD`, inclusive); omitted = today */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $to = null;

    /** @var int How many responses are listed, the largest first (at most 100) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public int $limit = 20;
}
