<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The move of the caller's own conversation of its personal space or of a shared space into one of the application's
 * own spaces ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovesService::moveConversationToApplicationAgentSpace()}).
 */
class AIConversationApplicationAgentSpaceMovePostRequestDto extends RequestDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var int The id of the application space (a space without an anchor) the caller may use */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public int $targetAgentSpaceId;

    /** @var bool The owner confirmed that everyone who works in the target space will read the whole conversation; refused without it */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $confirmSharing = false;
}
