<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionReadBoundaryChoicesGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var string MAIL, CALENDAR, CONTACTS, FILES or CHAT */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $capability = '';
}
