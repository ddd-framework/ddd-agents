<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The period of a quality read. */
class AdminAgentQualityRangeGetRequestDto extends RequestDto
{
    /** @var string|null The first day of the period (`YYYY-MM-DD`, inclusive); omitted = 7 days up to `to` */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $from = null;

    /** @var string|null The last day of the period (`YYYY-MM-DD`, inclusive); omitted = today */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $to = null;
}
