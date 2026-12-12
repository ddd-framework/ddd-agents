<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * A conversation start that names the anchored space it works in ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService}):
 * the application's routed start method takes this request and hands `agentSpaceKey` to
 * {@see \DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationControllerHooksTrait::findAnchoredAgentSpaceOfStartRequest()}.
 * An application that adds fields of its own derives this class.
 */
class AIConversationStartInAgentSpacePostRequestDto extends AIConversationStartWithMessagePostRequestDto
{
    /**
     * @var string|null The key of the space (`shared:<audienceKey>`, `personal`; `record:<kind>:<id>` is reserved), as
     * the space list answers it; omit it for the caller's default space. A named space is that space or a refusal,
     * never account level instead. Ignored when the request names an `agentSpaceId`.
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $agentSpaceKey = null;
}
