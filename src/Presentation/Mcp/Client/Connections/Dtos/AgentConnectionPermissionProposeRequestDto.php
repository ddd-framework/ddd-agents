<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AgentConnectionPermissionProposeRequestDto extends RequestDto
{
    /** @var string The connection the refused step used (its name or id), as the refusal named it */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $connection = '';

    /** @var string MAIL, CALENDAR, CONTACTS, FILES or CHAT */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $capability = '';

    /** @var string The operation the refused step needed: READ, DRAFT, CREATE, UPDATE, DELETE or SEND */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $operation = '';
}
