<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The whole diff of one recorded file change.
 */
class AIConversationFileChangeDiffGetRequestDto extends RequestDto
{
    /** @var int The id of the recorded file change */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $fileChangeId;
}
