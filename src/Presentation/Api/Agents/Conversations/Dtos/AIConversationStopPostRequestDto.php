<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Stops the turn that runs in one conversation; the conversation stays open.
 */
class AIConversationStopPostRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;
}
