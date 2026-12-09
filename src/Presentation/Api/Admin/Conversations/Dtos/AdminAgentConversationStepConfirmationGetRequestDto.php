<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * One stored step of an inspected agent conversation (an `OwnerStepConfirmation` widget of an answer names it).
 */
class AdminAgentConversationStepConfirmationGetRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var int The id of the stored step */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $stepConfirmationId;
}
