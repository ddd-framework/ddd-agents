<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The records one conversation worked on.
 */
class AIConversationWorkedSubjectsGetRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var int|null The id of the last row of the previous page (`nextAfterId` of its answer); none = the first page */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $afterId = null;

    /** @var int|null The most rows of the page (at most 500, the default) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $limit = null;
}
