<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The runs of an inspected conversation's background-job tools, optionally of one round.
 */
class AdminAgentConversationRunsGetRequestDto extends AdminAgentConversationGetRequestDto
{
    /** @var int|null Only the runs of this round (turn number, from 1) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $turnNumber = null;
}
