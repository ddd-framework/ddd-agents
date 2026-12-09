<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The step lines of a chat conversation's running turn, read-only (no narrator call) */
class AdminAgentConnectionChatActivityGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var int The conversation row (`agentConnectionThreadId` of the list) */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $conversationId;

    /** @var int|null The message that started the turn the lines follow; empty = the newest turn */
    #[Parameter(in: Parameter::QUERY)]
    public ?int $turnMessageId = null;
}
