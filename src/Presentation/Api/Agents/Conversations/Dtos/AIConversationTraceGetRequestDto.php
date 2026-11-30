<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The turn trace of one conversation: a window of its turns with their steps.
 */
class AIConversationTraceGetRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /**
     * @var string|null The detail level asked for: `RESULT`, `STEPS` or `DEBUG`. The server never answers above the
     *     maximum of the caller's trace view policy; omitted = the policy's default level.
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $detailLevel = null;

    /** @var int|null The first turn of the window (turns are numbered from 1, oldest first); omitted = the newest turns */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $fromTurnNumber = null;

    /** @var int|null Turns of the window (default 20, at most 100) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $limit = null;

    /**
     * @var int|null Only the turns that hold a row after this position (`newestMessageIndex` of the answer before),
     *     each of them whole: the read of a client that follows a running turn. Wins over the turn window.
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $afterMessageIndex = null;
}
