<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The optimisation goals an existing conversation runs under from its next model call on.
 */
class AIConversationOptimisationGoalsPostRequestDto extends RequestDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var string[] The goals in the order of priority (`COST`, `QUALITY`, `SPEED`, each once); empty = back to the host's default */
    #[Parameter(in: Parameter::BODY, required: true)]
    public array $goals = [];
}
