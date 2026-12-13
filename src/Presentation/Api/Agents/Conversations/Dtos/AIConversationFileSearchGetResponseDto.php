<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\Drives\AgentFileSearchResult;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * A `findFiles` search for the file search widget, read under the rights of the person viewing it: the hits that
 * person may open (the others only counted in `hiddenHitCount`), where the search looked, what it left out and why,
 * how long it took and when it ran.
 */
class AIConversationFileSearchGetResponseDto extends RestResponseDto
{
    /** @var AgentFileSearchResult The search, hits filtered for the viewer */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentFileSearchResult $fileSearch;
}
