<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * One page of the records an inspected conversation worked on (keyset over the row id).
 */
class AdminAgentConversationWorkedSubjectsGetRequestDto extends AdminAgentConversationGetRequestDto
{
    /** @var int|null The id of the last row of the previous page (`nextAfterId` of its answer); none = the first page */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $afterId = null;

    /** @var int|null The most rows of the page (at most 500, the default) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $limit = null;
}
