<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * What the model call that produced one message was made of. Any message of the conversation can be asked for.
 */
class AIConversationMessageContextCompositionGetRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var int The id of the message */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $messageId;
}
