<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The step lines of an inspected conversation's running turn, read-only (no narrator call).
 */
class AdminAgentConversationActivityGetRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var int|null The message that started the turn the lines follow; empty = the newest turn */
    #[Parameter(in: Parameter::QUERY)]
    public ?int $turnMessageId = null;
}
