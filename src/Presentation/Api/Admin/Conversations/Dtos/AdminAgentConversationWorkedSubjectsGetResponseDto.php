<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubjectEntries;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The records one inspected conversation (with its sub-agents) worked on, oldest first: facts only (counts, calls,
 * times, the record's name and link).
 */
class AdminAgentConversationWorkedSubjectsGetResponseDto extends RestResponseDto
{
    /** The records worked on, oldest first (one page) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AIConversationWorkedSubjectEntries $workedSubjects;

    /** @var int|null The id to ask the next page with (`afterId`); null when this page is the last */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $nextAfterId = null;
}
