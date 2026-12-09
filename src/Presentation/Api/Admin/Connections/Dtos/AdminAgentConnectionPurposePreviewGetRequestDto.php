<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionPurposePreviewGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;
    /** @var string PERSONAL, AGENT or TEAM (the current one: the reset to its preset) */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $purpose = '';
}
