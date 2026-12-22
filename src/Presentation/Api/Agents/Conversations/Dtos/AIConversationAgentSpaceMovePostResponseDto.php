<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceChoice;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The space a conversation works in after its switch.
 */
class AIConversationAgentSpaceMovePostResponseDto extends RestResponseDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $aiConversationId;

    /** @var int The id of the space the conversation works in now */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $agentSpaceId;

    /** @var string The key of that space */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $agentSpaceKey;

    /** @var AgentSpaceChoice The description of that space (label, icon, kind) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentSpaceChoice $agentSpaceChoice;

    /**
     * @var int|null The working context of the moved conversation: the application's space it was moved from (when the
     * personal space runs beside the application's own spaces), else what it had; null = none
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $workingContextAgentSpaceId = null;
}
