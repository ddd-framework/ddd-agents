<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Subjects;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One record a conversation worked on, as a client reads it ({@see AIConversationWorkedSubject}): which record, how
 * often it was changed or a change held for the owner, the first and the newest call on it (jump targets into the
 * trace), the first and the last touch, and the record's name and link as the application's describer gives them now.
 * Facts only: never what the conversation said.
 *
 * @phpstan-consistent-constructor
 */
class AIConversationWorkedSubjectEntry extends ValueObject
{
    /** @var int|null The conversation of the calls (a sub-agent's own id when a sub-agent worked on the record) */
    public ?int $aiConversationId = null;

    /** @var int|null The root of the delegation tree: the run */
    public ?int $rootConversationId = null;

    /** @var int|null The account that owns the conversation */
    public ?int $accountId = null;

    /** @var int|null The space the conversation works for; null at account level */
    public ?int $agentSpaceId = null;

    /** @var string|null The fully qualified class of the record, without a leading backslash */
    public ?string $subjectEntityClass = null;

    /** @var int|null The id of the record */
    public ?int $subjectEntityId = null;

    /** @var int The writing calls on the record that ran without an error */
    public int $writeCallCount = 0;

    /** @var int The writing calls on the record held for the owner's consent */
    public int $heldCallCount = 0;

    /** @var string|null The provider's id of the first call on the record */
    public ?string $firstToolCallId = null;

    /** @var string|null The provider's id of the newest call on the record */
    public ?string $lastToolCallId = null;

    /** @var DateTime|null The first touch */
    public ?DateTime $firstWorkedAt = null;

    /** @var DateTime|null The newest touch */
    public ?DateTime $lastWorkedAt = null;

    /** @var string|null The record's display name as the application's describer gives it now; data, never markup */
    public ?string $name = null;

    /** @var string|null Where the reader opens the record: an absolute URL or a path of the application */
    public ?string $link = null;

    /**
     * @param AIConversationWorkedSubject $aIConversationWorkedSubject
     * @param AIConversationSubjectDescription|null $aIConversationSubjectDescription null when no describer answered
     * @return static
     */
    public static function of(AIConversationWorkedSubject $aIConversationWorkedSubject, ?AIConversationSubjectDescription $aIConversationSubjectDescription): static
    {
        $aIConversationWorkedSubjectEntry = new static();
        $aIConversationWorkedSubjectEntry->aiConversationId = $aIConversationWorkedSubject->aiConversationId ?? null;
        $aIConversationWorkedSubjectEntry->rootConversationId = $aIConversationWorkedSubject->rootConversationId ?? null;
        $aIConversationWorkedSubjectEntry->accountId = $aIConversationWorkedSubject->accountId ?? null;
        $aIConversationWorkedSubjectEntry->agentSpaceId = $aIConversationWorkedSubject->agentSpaceId ?? null;
        $aIConversationWorkedSubjectEntry->subjectEntityClass = $aIConversationWorkedSubject->subjectEntityClass ?? null;
        $aIConversationWorkedSubjectEntry->subjectEntityId = $aIConversationWorkedSubject->subjectEntityId ?? null;
        $aIConversationWorkedSubjectEntry->writeCallCount = $aIConversationWorkedSubject->writeCallCount ?? 0;
        $aIConversationWorkedSubjectEntry->heldCallCount = $aIConversationWorkedSubject->heldCallCount ?? 0;
        $aIConversationWorkedSubjectEntry->firstToolCallId = $aIConversationWorkedSubject->firstToolCallId ?? null;
        $aIConversationWorkedSubjectEntry->lastToolCallId = $aIConversationWorkedSubject->lastToolCallId ?? null;
        $createdTime = $aIConversationWorkedSubject->getCreatedTime();
        $modifiedTime = $aIConversationWorkedSubject->getModifiedTime();
        $aIConversationWorkedSubjectEntry->firstWorkedAt = $createdTime !== null ? DateTime::fromTimestamp($createdTime->getTimestamp()) : null;
        $aIConversationWorkedSubjectEntry->lastWorkedAt = $modifiedTime !== null ? DateTime::fromTimestamp($modifiedTime->getTimestamp()) : null;
        $aIConversationWorkedSubjectEntry->name = $aIConversationSubjectDescription?->name;
        $aIConversationWorkedSubjectEntry->link = $aIConversationSubjectDescription?->link;
        return $aIConversationWorkedSubjectEntry;
    }

    /** The record of the entry. */
    public function toSubject(): AIConversationSubject
    {
        return AIConversationSubject::of((string)$this->subjectEntityClass, (int)$this->subjectEntityId);
    }
}
