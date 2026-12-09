<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** One stored step of a chat conversation (its approval card, or a step widget of the transcript) */
class AdminAgentConnectionChatStepConfirmationGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var int The conversation row (`agentConnectionThreadId` of the list) */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $conversationId;

    /** @var int The id of the stored step */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $stepConfirmationId;
}
