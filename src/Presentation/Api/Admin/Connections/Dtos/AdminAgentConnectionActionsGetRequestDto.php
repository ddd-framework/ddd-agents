<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Range;

class AdminAgentConnectionActionsGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var int At most this many actions (1–200) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Range(min: 1, max: 200)]
    public int $limit = 50;

    /** @var int Skip this many of the newest actions */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Range(min: 0)]
    public int $offset = 0;
}
