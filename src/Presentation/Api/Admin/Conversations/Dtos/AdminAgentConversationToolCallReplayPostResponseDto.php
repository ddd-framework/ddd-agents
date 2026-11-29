<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentToolCallReplay;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * What a stored read-only tool call answers when it is run again.
 */
class AdminAgentConversationToolCallReplayPostResponseDto extends RestResponseDto
{
    /** @var AgentToolCallReplay The answer of the tool now, beside what the stored call names */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentToolCallReplay $replay;
}
