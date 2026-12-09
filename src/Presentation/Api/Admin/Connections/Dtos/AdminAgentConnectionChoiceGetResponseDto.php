<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionChoiceTable;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionName;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionChoiceGetResponseDto extends RestResponseDto
{
    /** @var AgentConnectionChoiceTable|null The table of the space; null when the connections reach no space */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public ?AgentConnectionChoiceTable $choice = null;

    /** @var AgentConnectionPermissionName[] The spaces a table can be shown for (kind AGENT_SPACE), by name */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $agentSpaces = [];
}
