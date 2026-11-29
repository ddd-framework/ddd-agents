<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionDriveRootReleasePostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $driveRootId;

    /** @var int The agent space that may use the root (one of `releasableAgentSpaceIds`) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public int $agentSpaceId;
}
