<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The optimisation goals of an existing conversation (read).
 */
class AIConversationOptimisationGoalsGetRequestDto extends RequestDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;
}
