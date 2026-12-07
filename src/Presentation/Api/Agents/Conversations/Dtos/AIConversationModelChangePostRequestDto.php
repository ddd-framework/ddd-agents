<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The model the next turns of an existing conversation run on (the model picker of the chat).
 */
class AIConversationModelChangePostRequestDto extends RequestDto
{
    /** @var int The id of the conversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var string A model name of the picker list (`GET …/selectable-models`) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $aiModelName;
}
