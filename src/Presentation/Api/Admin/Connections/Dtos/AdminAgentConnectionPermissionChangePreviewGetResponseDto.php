<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionChangePreview;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionProfile;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionPermissionChangePreviewGetResponseDto extends RestResponseDto
{
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionPermissionChangePreview $preview;

    /** @var AgentConnectionPermissionProfile|null The profile after the change (a write's answer) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionPermissionProfile $profile = null;
}
