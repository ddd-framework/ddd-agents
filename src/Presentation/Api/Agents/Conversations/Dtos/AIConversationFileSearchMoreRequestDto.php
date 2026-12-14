<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The next page of ONE place of the `findFiles` search of a tool call (the file search widget's "More" of a set)
 */
class AIConversationFileSearchMoreRequestDto extends RequestDto
{
    /** @var int The conversation the search was made in */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var string The tool call id of the `findFiles` call (the block's `hitsFromToolCallId`) */
    #[Parameter(in: Parameter::PATH, required: true)]
    public string $toolCallId;

    /** @var string The continuation of the place's set (from the stored search or the previous page of that place) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $continuation;
}
