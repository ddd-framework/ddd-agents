<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The switch of an existing conversation into another anchored space of the caller
 * ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovesService}).
 */
class AIConversationAgentSpaceMovePostRequestDto extends RequestDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var string The key of the target space (`personal`, `shared:<audienceKey>`), as the space list answers it */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $agentSpaceKey;

    /**
     * @var bool The owner confirmed that the members of the target's audience will read the whole conversation: needed
     * for a move from the personal space into a shared space, refused without it
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $confirmSharing = false;
}
