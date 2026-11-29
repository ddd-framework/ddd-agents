<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The state of an agent conversation after an admin drove it.
 */
class AdminAgentConversationDrivePostResponseDto extends RestResponseDto
{
    /** @var int The conversation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $aiConversationId;

    /** @var string|null The run state of the conversation after the call */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $runState = null;

    /** @var bool Whether the turn runs on a worker (the answer arrives later) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isAsync = true;
}
