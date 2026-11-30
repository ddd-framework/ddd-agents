<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The turn trace of one inspected agent conversation: a window of its turns with their steps.
 */
class AdminAgentConversationTraceGetRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /**
     * @var string|null The detail level asked for: `RESULT`, `STEPS` or `DEBUG`. The server never answers above the
     *     maximum of the inspector's trace view policy; omitted = the policy's default level.
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $detailLevel = null;

    /** @var int|null The first turn of the window (turns are numbered from 1, oldest first); omitted = the newest turns */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $fromTurnNumber = null;

    /** @var int|null Turns of the window (default 20, at most 100) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $limit = null;

    /** @var int|null Only the turns that hold a row after this position (`newestMessageIndex` of the answer before), each of them whole */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $afterMessageIndex = null;

    /** @var bool Whether rows an admin truncated are part of the trace (marked as truncated) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $includeTruncated = false;
}
