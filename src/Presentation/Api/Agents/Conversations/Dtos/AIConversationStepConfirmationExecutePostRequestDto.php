<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The owner's click on "Run": runs the stored step once, when the hash the widget carried still matches it.
 */
class AIConversationStepConfirmationExecutePostRequestDto extends AIConversationStepConfirmationGetRequestDto
{
    /** @var string The hash of the step as the widget showed it */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $contentHash;
}
