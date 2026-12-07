<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionStatusViews;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The live state of the connections a `ConnectionStatus` widget names, as the viewer reaches them in the
 * conversation's space.
 */
class AIConversationConnectionsGetResponseDto extends RestResponseDto
{
    /** @var AgentConnectionStatusViews The connections, in the order named; one the viewer does not reach is left out */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionStatusViews $connections;
}
