<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Sets or clears the working context of the caller's own conversation of its personal space
 * ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService::changeWorkingContextOfConversation()}).
 */
class AIConversationWorkingContextPostRequestDto extends RequestDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /**
     * @var int|null The id of one of the application's own spaces the owner is looking at; omit it (or send none) to
     * clear the working context. A shared or personal space is refused (400), a space the caller may not use too (403)
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $workingContextAgentSpaceId = null;
}
