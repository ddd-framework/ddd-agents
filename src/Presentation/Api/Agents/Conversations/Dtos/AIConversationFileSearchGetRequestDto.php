<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The `findFiles` search of one tool call of a conversation, as the file search widget (`FileSearchResults`) reads it.
 */
class AIConversationFileSearchGetRequestDto extends RequestDto
{
    /** @var int The conversation the search was made in */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var string The tool call id of the `findFiles` call (the block's `hitsFromToolCallId`) */
    #[Parameter(in: Parameter::PATH, required: true)]
    public string $toolCallId;
}
