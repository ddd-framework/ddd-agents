<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionLevelName;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionProfile;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionPermissionsGetResponseDto extends RestResponseDto
{
    /** @var AgentConnectionPermissionProfile[] */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $profiles = [];

    /** @var bool The account may manage the system connections */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $mayManageSystemConnections = false;

    /** @var string[] The capabilities whose own level the application caps for at least one listed connection */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $cappedCapabilities = [];

    /** @var AgentConnectionLevelName[] The name of every level per capability ("invite with approval" for CALENDAR) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $levelNames = [];
}
