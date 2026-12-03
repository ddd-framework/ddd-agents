<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * One step of the conversation that waits for the owner's click (the OwnerStepConfirmation widget names it).
 */
class AIConversationStepConfirmationGetRequestDto extends RequestDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var int The id of the stored step */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $stepConfirmationId;
}
