<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\ControlPanel\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request for the agent spaces conversations were started for in a period. */
class AdminAgentSpacesGetRequestDto extends RequestDto
{
    /** @var string|null The first day of the period (`YYYY-MM-DD`, inclusive); omitted = 30 days up to `to` */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $from = null;

    /** @var string|null The last day of the period (`YYYY-MM-DD`, inclusive); omitted = today */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $to = null;

    /** @var int How many spaces are listed, the busiest first (at most 200) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public int $limit = 100;
}
