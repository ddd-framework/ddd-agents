<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The working context of a conversation after it was set or cleared.
 */
class AIConversationWorkingContextPostResponseDto extends RestResponseDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $aiConversationId;

    /** @var int|null The id of the space the conversation now names as its working context; null = none */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public ?int $workingContextAgentSpaceId = null;

    /** @var bool Whether the caller may use that working context now (tools default to it) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isWorkingContextAvailable = false;
}
