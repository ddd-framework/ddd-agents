<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The whole stored result of one tool call: the read behind a result the trace cut.
 */
class AIConversationToolCallResultGetRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var int The id of the tool-call message */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $messageId;
}
