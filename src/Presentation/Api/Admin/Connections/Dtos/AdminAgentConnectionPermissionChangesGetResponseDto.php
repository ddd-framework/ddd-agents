<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChanges;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionName;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionPermissionChangesGetResponseDto extends RestResponseDto
{
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionPermissionChanges $changes;

    /** @var AgentConnectionPermissionName[] The names of the accounts, connections and spaces the entries name */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $names = [];
}
