<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionDriveRootsGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var bool Also the roots that ended (revoked by a person, lost at the provider) and the releases taken back */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $includeRevoked = true;
}
