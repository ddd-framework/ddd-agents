<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The whole stored result of one tool call (credentials shortened).
 */
class AIConversationToolCallResultGetResponseDto extends RestResponseDto
{
    /** @var int The tool-call message */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $messageId;

    /** @var string The result */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $result = '';

    /** @var int Characters of the result */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $resultChars = 0;
}
