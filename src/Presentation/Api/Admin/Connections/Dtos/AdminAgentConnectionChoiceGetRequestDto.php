<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionChoiceGetRequestDto extends RequestDto
{
    /** @var int|null The agent space; empty = the first of the spaces the listed connections reach */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $agentSpaceId = null;

    /** @var bool The viewer's own conversations (the place "owner") instead of a space */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $ownPlace = false;
}
