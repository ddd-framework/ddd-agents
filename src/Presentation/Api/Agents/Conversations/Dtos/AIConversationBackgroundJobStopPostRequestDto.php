<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The owner stops one background job of the conversation (the Stop button of its line in the chat).
 */
class AIConversationBackgroundJobStopPostRequestDto extends RequestDto
{
    /** @var int The id of the conversation (the root of the tree the job belongs to, or one of its sub-agents) */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var int The id of the background job (`#12`) */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $agentBackgroundJobId;
}
