<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The turn trace of one inspected agent conversation.
 */
class AdminAgentConversationTraceGetResponseDto extends RestResponseDto
{
    /** @var AgentTurnTraces The turns of the window with their steps */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentTurnTraces $trace;
}
