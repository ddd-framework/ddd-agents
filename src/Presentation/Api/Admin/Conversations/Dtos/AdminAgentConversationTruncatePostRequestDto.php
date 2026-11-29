<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Truncates one agent conversation from a position: the rows from there on leave the context and stay stored, marked.
 */
class AdminAgentConversationTruncatePostRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var int The first position (`indexInConversation`) that is truncated */
    #[Parameter(in: Parameter::BODY, required: true)]
    public int $fromIndex;
}
