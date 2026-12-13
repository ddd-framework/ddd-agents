<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The optimisation goals of a conversation: the ones it runs under, its own, the host's default, the goals there are and
 * whether the caller may change them.
 */
class AIConversationOptimisationGoalsResponseDto extends RestResponseDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $aiConversationId;

    /** @var string[] The goals the conversation runs under, the first the most important: its own, else the host's default; empty = none */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $goals = [];

    /** @var string[] The goals set on the conversation itself; empty = the host's default applies */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $conversationGoals = [];

    /** @var string[] The host's default goals (`AI.optimisationGoals.default`) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $defaultGoals = [];

    /** @var string[] Every goal there is: `COST`, `QUALITY`, `SPEED` */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $availableGoals = [];

    /** @var bool Whether the caller may change the goals (the account right `setOptimisationGoals`) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $mayChange = false;
}
