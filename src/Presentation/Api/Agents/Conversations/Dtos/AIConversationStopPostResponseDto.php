<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Whether the running turn of the conversation was stopped.
 */
class AIConversationStopPostResponseDto extends RestResponseDto
{
    /** @var bool Whether a turn was stopped (false: none ran, or it had ended before the call) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isStopped = false;

    /** @var string|null The run state of the conversation after the call */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $runState = null;
}
