<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationHeader;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabel;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceViewPolicy;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The header of one inspected agent conversation.
 */
class AdminAgentConversationGetResponseDto extends RestResponseDto
{
    /** @var AgentInspectConversationHeader The header: identity, model and settings, cost and tokens of the tree, run, task plan, context */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectConversationHeader $header;

    /** @var AgentInspectLabel|null The application's label of the account */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentInspectLabel $accountLabel = null;

    /** @var AgentInspectLabel|null The application's label of the agent space */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentInspectLabel $agentSpaceLabel = null;

    /**
     * @var AgentTraceViewPolicy The reader's trace view policy: the highest and the default detail level (`RESULT`,
     *     `STEPS`, `DEBUG`) and whether the client shows the switch between them. The server never builds a trace read
     *     above `maxDetailLevel`.
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentTraceViewPolicy $traceViewPolicy;
}
