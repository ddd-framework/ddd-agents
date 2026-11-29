<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceMessage;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * One message of an inspected agent conversation with its whole text (credentials shortened, never cut).
 */
class AdminAgentConversationMessageTextGetResponseDto extends RestResponseDto
{
    /** @var AgentTraceMessage The message with its whole text */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentTraceMessage $message;
}
