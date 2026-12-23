<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionLayerStatus;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceViewPolicy;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AIConversationGetResponseDto extends RestResponseDto
{
    /** @var AIConversation The requested AIConversation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AIConversation $aiConversation;

    /** @var AgentDecisionLayerStatus|null present only while an ADMIN impersonates the customer (the impersonation panel's resolved line). */
    public ?AgentDecisionLayerStatus $decisionLayer = null;

    /**
     * @var AgentTraceViewPolicy|null The reader's trace view policy of this conversation, set by the conversation read
     *     (`GET /{aiConversationId}`): the highest and the default detail level of the turn trace (`RESULT`, `STEPS`,
     *     `DEBUG`) and whether the client shows the switch between them. Null on the answers of the write routes.
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentTraceViewPolicy $traceViewPolicy = null;

    /**
     * @var bool|null Whether the signed-in reader may write into this conversation, set by the conversation read
     *     (`GET /{aiConversationId}`) with the rule of the write routes (the owner rule): false for a member of a shared
     *     space who reads a colleague's conversation, whose writes answer 404. The client then shows the conversation
     *     read-only. Null on the answers of the write routes.
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?bool $isWritableByReader = null;
}
