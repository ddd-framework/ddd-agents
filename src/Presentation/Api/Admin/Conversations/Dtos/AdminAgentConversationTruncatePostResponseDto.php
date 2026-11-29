<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * How many rows of an agent conversation were truncated.
 */
class AdminAgentConversationTruncatePostResponseDto extends RestResponseDto
{
    /** @var int Rows truncated by the call */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $truncatedMessageCount = 0;
}
