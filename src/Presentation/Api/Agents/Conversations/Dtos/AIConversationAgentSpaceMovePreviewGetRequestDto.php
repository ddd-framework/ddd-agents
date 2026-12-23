<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The read-only preview of moving the caller's own conversation into another space
 * ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovePreviewsService}): exactly one of `agentSpaceKey` (an
 * anchored space) and `targetAgentSpaceId` (an application space).
 */
class AIConversationAgentSpaceMovePreviewGetRequestDto extends RequestDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var string|null The key of an anchored target space (`personal`, `shared:<audienceKey>`), as the space list answers it */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $agentSpaceKey = null;

    /** @var int|null The id of an application space (a space without an anchor) as the target */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $targetAgentSpaceId = null;
}
