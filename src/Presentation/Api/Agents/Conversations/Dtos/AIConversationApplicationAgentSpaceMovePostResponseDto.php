<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The application space a conversation works in after its move (it carries no working context there).
 */
class AIConversationApplicationAgentSpaceMovePostResponseDto extends RestResponseDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $aiConversationId;

    /** @var int The id of the application space the conversation works in now */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $agentSpaceId;
}
