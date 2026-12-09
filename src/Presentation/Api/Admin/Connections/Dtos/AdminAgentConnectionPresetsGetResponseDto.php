<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionLevelName;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPurposePreset;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionPresetsGetResponseDto extends RestResponseDto
{
    /** @var AgentConnectionPurposePreset[] One starting profile per purpose (PERSONAL, AGENT, TEAM), each with a level per capability */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $presets = [];

    /** @var AgentConnectionLevelName[] The name of every level per capability */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $levelNames = [];
}
