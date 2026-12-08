<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationSummary;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatTurnTraces;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionChatConversationGetResponseDto extends RestResponseDto
{
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionChatConversationSummary $conversation;

    /** @var AgentConnectionThreadMessages The chat messages the conversation read, oldest first, each with its marker */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionThreadMessages $messages;

    /** @var AgentConnectionChatTurnTraces One trace per turn (trigger, decision, rights account, models, tools, time, cost, link) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionChatTurnTraces $turns;
}
