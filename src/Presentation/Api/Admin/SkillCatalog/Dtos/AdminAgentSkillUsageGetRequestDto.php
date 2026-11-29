<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\SkillCatalog\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The period of a usage read of the skill catalog (purposes, skill loads). */
class AdminAgentSkillUsageGetRequestDto extends RequestDto
{
    /** @var string|null The first day of the period (`YYYY-MM-DD`, inclusive); omitted = 14 days up to `to` */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $from = null;

    /** @var string|null The last day of the period (`YYYY-MM-DD`, inclusive); omitted = today */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $to = null;
}
