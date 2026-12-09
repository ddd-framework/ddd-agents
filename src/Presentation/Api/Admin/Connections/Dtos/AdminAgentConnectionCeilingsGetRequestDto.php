<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionCeilingsGetRequestDto extends RequestDto
{
    /** @var bool Read the configuration again (no cache) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $noCache = false;
}
