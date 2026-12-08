<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** One chat conversation of a connection */
class AdminAgentConnectionChatConversationGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var int The conversation row (`agentConnectionThreadId` of the list) */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $conversationId;
}
