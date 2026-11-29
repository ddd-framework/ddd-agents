<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Whether the live run of an agent conversation was cancelled; a cancelled conversation is closed.
 */
class AdminAgentConversationCancelPostResponseDto extends RestResponseDto
{
    /** @var bool Whether a live run was cancelled (false: the conversation held none) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isCancelled = false;

    /** @var string|null The run state of the conversation after the call */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $runState = null;
}
