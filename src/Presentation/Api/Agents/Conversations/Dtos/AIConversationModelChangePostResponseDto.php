<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The model the next turns of the conversation run on, after the change.
 */
class AIConversationModelChangePostResponseDto extends RestResponseDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $aiConversationId;

    /** @var string The model name now stored on the conversation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $aiModelName;
}
