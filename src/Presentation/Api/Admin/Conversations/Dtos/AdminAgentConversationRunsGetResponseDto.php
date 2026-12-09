<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRoundCounts;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRuns;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Every run of an inspected conversation's background-job tools, newest first: detached runs with their job and runs
 * that ended in their step ("lief im Schritt"), with the counts per round. Empty when the inspector reads the answers
 * only.
 */
class AdminAgentConversationRunsGetResponseDto extends RestResponseDto
{
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectRuns $runs;

    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectRoundCounts $roundCounts;
}
