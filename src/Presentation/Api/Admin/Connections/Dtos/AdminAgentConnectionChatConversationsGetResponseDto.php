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

    /**
     * @var string|null Set while the database lacks the schema of the chat conversations (the DDL of 0.33 has not run):
     * the list is empty then and this names what is missing; null otherwise
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $schemaMissingNote = null;

    /** @var string|null The address of the Slack workspace (`https://<workspace>.slack.com/`) the channel links open in; null when not known */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $workspaceUrl = null;
}
