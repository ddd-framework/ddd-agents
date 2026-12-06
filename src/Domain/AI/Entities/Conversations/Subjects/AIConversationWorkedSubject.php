<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Subjects;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\Subjects\DBAIConversationWorkedSubject;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * A record a conversation WORKED on: one row per conversation and record, in its own table
 * `AIConversationWorkedSubjects`. The second kind of binding next to the subject a conversation is ABOUT
 * ({@see AIConversationSubjectBinding}, at most one, set at the start): a conversation works on any number of records,
 * and the row grows with every writing tool call on the record.
 *
 * "Worked on" means changed or tried to change: only a WRITE or DELETE tool binds, through its declaration
 * ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolWorksOnSubject}) or its own report
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::addWorkedSubject()}). A read never
 * binds, a list or a search never binds, a call that failed binds nothing, a write held for the owner's consent counts
 * as a try ({@see $heldCallCount}). The rows are written by the package alone
 * ({@see AIConversationWorkedSubjectsService::recordWorkedSubjectsOfToolCall()}), fail-open, and never reach the
 * model's context or any permission: they are facts for people (the record's screen, the conversation's screen).
 *
 * The row stores the call's own conversation (a sub-agent keeps its own) and the root of its delegation tree (the run),
 * the account and the space for the read rights without a join, and the first and the last tool call as jump targets.
 * What the record is called is asked at read time from the application's describer.
 *
 * @method static AIConversationWorkedSubjectsService getService()
 * @method static DBAIConversationWorkedSubject getRepoClassInstance(string $repoType = null)
 */
// the upsert key, and the records of one conversation
#[DatabaseIndex(DatabaseIndex::TYPE_UNIQUE, ['aiConversationId', 'subjectEntityClass', 'subjectEntityId'])]
// the conversations that worked on one record
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['subjectEntityClass', 'subjectEntityId'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAIConversationWorkedSubject::class)]
class AIConversationWorkedSubject extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string The service lives under Services/Conversations/ */
    public const string SERVICE_NAME = AIConversationWorkedSubjectsService::class;

    /** @var int|null The conversation of the tool call (a delegation child keeps its own id here) */
    #[NotNull]
    public ?int $aiConversationId;

    /** @var int|null The root of the delegation tree the conversation belongs to (its own id for a root): the run */
    #[NotNull]
    public ?int $rootConversationId;

    /** @var int|null The account that owns the conversation (copied for the read rights) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $accountId;

    /** @var int|null The space the conversation works for; null at account level; indexed for reads by space (purges) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_INDEX)]
    public ?int $agentSpaceId;

    /** @var string|null {@see AIConversationSubject::$subjectEntityClass}, without a leading backslash */
    #[NotNull]
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $subjectEntityClass;

    /** @var int|null {@see AIConversationSubject::$subjectEntityId} */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $subjectEntityId;

    /** @var int The writing calls on the record that ran and answered without an error */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $writeCallCount = 0;

    /** @var int The writing calls on the record that were held for the owner's consent (tries, nothing changed yet) */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $heldCallCount = 0;

    /** @var string|null The provider's id of the first call on the record (the jump target; the message exists only after the call) */
    #[Length(max: 191)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $firstToolCallId;

    /** @var string|null The provider's id of the newest call on the record */
    #[Length(max: 191)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $lastToolCallId;

    /** @var AIConversation|null The conversation: the owner of the row; the row goes with it */
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE, onUpdateAction: DatabaseForeignKey::ACTION_CASCADE)]
    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    public ?AIConversation $aiConversation;

    /** The record this row stores. */
    public function toSubject(): AIConversationSubject
    {
        return AIConversationSubject::of((string)$this->subjectEntityClass, (int)$this->subjectEntityId);
    }

    /** Whether at least one writing call on the record ran (not only held tries). */
    public function wasChanged(): bool
    {
        return ($this->writeCallCount ?? 0) > 0;
    }
}
