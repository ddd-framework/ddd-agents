<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFilesPage;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * A page of an inspected conversation's files with the counts per round, the totals and state split, and the files the
 * calls did not store. Empty when the inspector reads the answers only.
 */
class AdminAgentConversationWorkspaceFilesGetResponseDto extends RestResponseDto
{
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectConversationFilesPage $workspace;
}
