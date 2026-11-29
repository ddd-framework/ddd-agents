<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The turn an evaluation case is drafted from: a conversation and one message of the turn, by id or by position. */
class AdminAgentQualityEvalCasePostRequestDto extends RequestDto
{
    /** @var int The conversation */
    #[Parameter(in: Parameter::BODY, required: true)]
    public int $conversationId;

    /** @var int|null The id of a message of the turn (the owner's message or any row after it) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $messageId = null;

    /** @var int|null Without `messageId`: the position of a message of the turn in the conversation */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $messageIndex = null;
}
