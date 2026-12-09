<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The permission profiles of the connections the signed-in account sees */
class AdminAgentConnectionPermissionsGetRequestDto extends RequestDto
{
    /** @var string|null Comma-separated connection ids: only these profiles (the comparison) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $connectionIds = null;
}
