<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChange;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * One recorded file change with its whole diff (credentials shortened).
 */
class AIConversationFileChangeDiffGetResponseDto extends RestResponseDto
{
    /** @var AgentTraceFileChange The file change */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentTraceFileChange $fileChange;

    /** @var string|null The whole diff; null for a change without one (a binary file, a file too large, a directory) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $diff = null;
}
