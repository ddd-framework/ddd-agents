<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChanges;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The recorded file changes of one conversation, oldest first; the diff preview only at the DEBUG level.
 */
class AIConversationFileChangesGetResponseDto extends RestResponseDto
{
    /** The file changes, oldest first */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentTraceFileChanges $fileChanges;
}
