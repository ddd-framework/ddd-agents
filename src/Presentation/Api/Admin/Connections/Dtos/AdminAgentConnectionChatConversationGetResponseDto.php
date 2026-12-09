<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationSummary;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatMessageRenderings;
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

    /**
     * @var AgentConnectionChatMessageRenderings How messages render through the agent chat's renderer (the person's
     *     files as tiles, the agent's post as its conversation message with widgets, an approval card as its step);
     *     empty where the text is hidden. A message without one keeps its plain text.
     */
    public AgentConnectionChatMessageRenderings $renderings;

    /** @var int|null The agent conversation behind the chat conversation (its steps and its change signal) */
    public ?int $aiConversationId = null;

    /** @var bool Whether a turn of the conversation runs right now */
    public bool $isRunning = false;
}
