<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationMetrics;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationSummaries;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionChatConversationsGetResponseDto extends RestResponseDto
{
    /** @var AgentConnectionChatConversationSummaries The conversations, newest first */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionChatConversationSummaries $conversations;

    /** @var AgentConnectionChatConversationMetrics The head numbers over the listed conversations */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionChatConversationMetrics $metrics;
}
