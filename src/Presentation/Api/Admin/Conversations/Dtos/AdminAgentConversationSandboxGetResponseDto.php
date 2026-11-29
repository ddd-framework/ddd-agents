<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSandboxChronicle;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The sandbox view of one inspected agent conversation from what is stored.
 */
class AdminAgentConversationSandboxGetResponseDto extends RestResponseDto
{
    /** @var AgentInspectSandboxChronicle The shell commands and file changes in time order, and the touched files by mount */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectSandboxChronicle $sandboxChronicle;
}
