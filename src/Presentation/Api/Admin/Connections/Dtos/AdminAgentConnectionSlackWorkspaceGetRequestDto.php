<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionSlackWorkspaceGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var bool Ask Slack again instead of a read of the last minutes (after an `/invite`); a wait Slack asked for still holds */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $refresh = false;
}
