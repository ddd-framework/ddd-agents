<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceCompactions;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The compaction nodes of one inspected agent conversation, in order, each with its summary.
 */
class AdminAgentConversationCompactionNodesGetResponseDto extends RestResponseDto
{
    /** @var AgentTraceCompactions The compaction nodes */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentTraceCompactions $compactionNodes;
}
