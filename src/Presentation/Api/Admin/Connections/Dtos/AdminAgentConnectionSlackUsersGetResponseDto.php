<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackUsers;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackWorkspaceRead;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionSlackUsersGetResponseDto extends RestResponseDto
{
    /** @var AgentConnectionSlackUsers The workspace's people (no bots, no deleted users), the linked ones with their account */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionSlackUsers $users;

    /** @var AgentConnectionSlackWorkspaceRead How the read went: read, missing scopes, rate limited, unavailable */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionSlackWorkspaceRead $workspaceRead;
}
