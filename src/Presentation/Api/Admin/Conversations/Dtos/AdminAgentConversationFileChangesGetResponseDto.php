<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChange;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The recorded file changes of one inspected agent conversation, oldest first, each with its diff preview.
 */
class AdminAgentConversationFileChangesGetResponseDto extends RestResponseDto
{
    /** @var AgentTraceFileChange[] The file changes, oldest first */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $fileChanges = [];
}
