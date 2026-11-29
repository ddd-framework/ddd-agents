<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectDelegationTree;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The delegation view of one inspected agent conversation.
 */
class AdminAgentConversationDelegationsGetResponseDto extends RestResponseDto
{
    /** @var AgentInspectDelegationTree The sub-agents with their runs and totals, the batches and the windows in which the conversation waited */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectDelegationTree $delegationTree;
}
