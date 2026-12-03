<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubject;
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

    /**
     * @var string|null With {@see $onlySubjectEntityId}: only the steps that worked on this record (and the turns that
     *     hold one) — the fully qualified entity class
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $onlySubjectEntityClass = null;

    /** @var int|null With {@see $onlySubjectEntityClass}: the id of the record */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $onlySubjectEntityId = null;

    /** The record the trace is narrowed to, or null when the request names none (or only half of it). */
    public function findOnlySubject(): ?AIConversationSubject
    {
        if ($this->onlySubjectEntityClass === null || trim($this->onlySubjectEntityClass) === '' || ($this->onlySubjectEntityId ?? 0) < 1) {
            return null;
        }
        return AIConversationSubject::of($this->onlySubjectEntityClass, (int)$this->onlySubjectEntityId);
    }
}
