<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJob;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * One piece of work that runs outside the agent's turn and whose end is reported into the conversation exactly once:
 * a command that still runs after the detach window (a sandbox exec), a wake-up the agent set (`wake_me`), a tool
 * call that outlasts the window (`tool.call`) or a download. One row per job in its own table `AgentBackgroundJobs`.
 *
 * The job belongs to the ROOT of the delegation tree ({@see $rootConversationId}); a sub-agent that starts one is kept
 * in {@see $startedByConversationId}. A provider ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProviderInterface},
 * by {@see $kind}) owns the work behind {@see $reference}; the core observes it ({@see $nextCheckAt}, {@see $checkCount}),
 * ends it once ({@see $state} leaves RUNNING by a conditional UPDATE) and reports it once ({@see $reportedAt} is the
 * exactly-once stamp, {@see $reportKind} says how). {@see $delivery} decides whether the end wakes the conversation.
 *
 * Written only by {@see AgentBackgroundJobsService} with the rights lifted or by atomic SQL; read under the read rights
 * of the conversation's account ({@see $accountId}, no join). A conversation without a row here behaves as before.
 *
 * @method static AgentBackgroundJobsService getService()
 * @method static DBAgentBackgroundJob getRepoClassInstance(string $repoType = null)
 */
// the shared question, stop, delete and status report: the unreported jobs of a root
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['rootConversationId', 'reportedAt'])]
// reaper: a check that got lost
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['state', 'nextCheckAt'])]
// reaper: past the deadline
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['state', 'deadlineAt'])]
// reaper: an end whose report is still missing
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['reportedAt', 'endedAt'])]
// a provider finds its job
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['kind', 'reference'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentBackgroundJob::class)]
class AgentBackgroundJob extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string The work runs (or ended and its outcome is still being collected: {@see $endedAt} is null until then) */
    public const string STATE_RUNNING = 'RUNNING';

    /** @var string The work ended as it should */
    public const string STATE_SUCCEEDED = 'SUCCEEDED';

    /** @var string The work ended with an error */
    public const string STATE_FAILED = 'FAILED';

    /** @var string The work was still running at {@see $deadlineAt} and was stopped */
    public const string STATE_TIMED_OUT = 'TIMED_OUT';

    /** @var string Stopped by the agent, the owner, a turn stop, a run cancel or the conversation's deletion */
    public const string STATE_CANCELLED = 'CANCELLED';

    /** @var string The work cannot be found any more (its session is gone, no provider knows its kind) */
    public const string STATE_LOST = 'LOST';

    /** @var string[] Every state */
    public const array STATES = [
        self::STATE_RUNNING, self::STATE_SUCCEEDED, self::STATE_FAILED, self::STATE_TIMED_OUT, self::STATE_CANCELLED,
        self::STATE_LOST,
    ];

    /** @var string[] The states a job ends in */
    public const array ENDED_STATES = [
        self::STATE_SUCCEEDED, self::STATE_FAILED, self::STATE_TIMED_OUT, self::STATE_CANCELLED, self::STATE_LOST,
    ];

    /** @var string The end is reported and wakes the conversation */
    public const string DELIVERY_RESUME = 'RESUME';

    /** @var string The end is reported and waits for the conversation's next turn */
    public const string DELIVERY_WITHOUT_RESUME = 'WITHOUT_RESUME';

    /** @var string[] Every delivery */
    public const array DELIVERIES = [self::DELIVERY_RESUME, self::DELIVERY_WITHOUT_RESUME];

    /** @var string The last reading: the work runs */
    public const string LIVE_STATUS_RUNNING = 'RUNNING';

    /** @var string The last reading: the work waits for the host (the provider answered the wait itself) */
    public const string LIVE_STATUS_WAITING_FOR_HOST = 'WAITING_FOR_HOST';

    /** @var string[] Every live status */
    public const array LIVE_STATUSES = [self::LIVE_STATUS_RUNNING, self::LIVE_STATUS_WAITING_FOR_HOST];

    /** @var string Reported by a signal row into the root */
    public const string REPORT_KIND_NOTIFICATION = 'NOTIFICATION';

    /** @var string Reported in a tool result (a detached `tool.call`) */
    public const string REPORT_KIND_TOOL_RESULT = 'TOOL_RESULT';

    /** @var string Reported inside the same step of a synchronous drive (console, evaluation) */
    public const string REPORT_KIND_SYNCHRONOUS_STEP = 'SYNCHRONOUS_STEP';

    /** @var string The agent stopped it (`stop_background_job`): its answer says so, no notification */
    public const string REPORT_KIND_AGENT_STOP = 'AGENT_STOP';

    /** @var string The owner stopped it: a notification without waking */
    public const string REPORT_KIND_OWNER_STOP = 'OWNER_STOP';

    /** @var string The owner stopped the turn: stamped in the stop's transaction */
    public const string REPORT_KIND_TURN_STOP = 'TURN_STOP';

    /** @var string The run was cancelled: stamped in the cancel's transaction */
    public const string REPORT_KIND_RUN_CANCEL = 'RUN_CANCEL';

    /** @var string The root conversation was deleted (or is gone): nothing is written into it */
    public const string REPORT_KIND_CONVERSATION_DELETED = 'CONVERSATION_DELETED';

    /** @var string[] Every report kind */
    public const array REPORT_KINDS = [
        self::REPORT_KIND_NOTIFICATION, self::REPORT_KIND_TOOL_RESULT, self::REPORT_KIND_SYNCHRONOUS_STEP,
        self::REPORT_KIND_AGENT_STOP, self::REPORT_KIND_OWNER_STOP, self::REPORT_KIND_TURN_STOP,
        self::REPORT_KIND_RUN_CANCEL, self::REPORT_KIND_CONVERSATION_DELETED,
    ];

    /** @var int|null The root of the delegation tree the job belongs to: its end is reported there */
    #[NotNull]
    public ?int $rootConversationId;

    #[LazyLoad(repoType: LazyLoadRepo::DB)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AIConversation $rootConversation;

    /**
     * @var int|null The conversation whose tool call started the job (the root or a sub-agent). No foreign key (the
     *      root's cascade removes the row); unsigned like the id it names (INT UNSIGNED on MariaDB, bigint on PostgreSQL)
     */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    #[DatabaseColumn(isUnsigned: true)]
    public ?int $startedByConversationId;

    /**
     * @var int|null The tool-call row that started the job ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::getToolCallOriginMessageId()});
     *      null for a start without a tool call (a resumption, the admin). The trace reads the job of a step by it. No foreign key (the
     *      root's cascade removes the row); unsigned like the message id it names
     */
    #[DatabaseColumn(isUnsigned: true)]
    public ?int $toolCallMessageId;

    /** @var string|null The model's id of the starting call */
    #[Length(max: 128)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $toolCallId;

    /** @var string|null The tool that started the job */
    #[Length(max: 128)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $toolName;

    /** @var int|null The account that owns the conversation (copied for the read rights) */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $accountId;

    /** @var int|null The space the conversation works for; null at account level; indexed for reads by space (purges) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_INDEX)]
    public ?int $agentSpaceId;

    /** @var string|null The workspace of the work (from the call's provenance or the provider) */
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $workspaceKey;

    /** @var string|null The provider's key ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProviderInterface::getKind()}) */
    #[NotNull]
    #[Length(max: 64)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $kind;

    /** @var string|null Where the provider finds its work; only the provider reads it */
    #[NotNull]
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $reference;

    /** @var string|null What the owner and the model read about the job */
    #[NotNull]
    #[Length(max: 255)]
    // TEXT: the stored form of a private conversation (encoded) is longer than the plain text the length allows
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $label;

    /** @var string|null {@see self::STATES} */
    #[NotNull]
    #[Choice(choices: self::STATES)]
    #[Length(max: 16)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $state;

    /** @var string|null {@see self::DELIVERIES} */
    #[NotNull]
    #[Choice(choices: self::DELIVERIES)]
    #[Length(max: 16)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $delivery;

    /**
     * @var string|null The last reading ({@see self::LIVE_STATUSES}); null before the first and after the end (every
     * end clears it; a row stored with a reading after its end is read without it, {@see clearLiveStatusWhenEnded()})
     */
    #[Choice(choices: self::LIVE_STATUSES)]
    #[Length(max: 32)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $liveStatus;

    /** @var string|null The note of the last reading */
    #[Length(max: 255)]
    // TEXT: the stored form of a private conversation (encoded) is longer than the plain text the length allows
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $liveNote;

    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $startedAt;

    /** @var DateTime|null The known end (a timer); null otherwise */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $dueAt;

    /** @var DateTime|null After it the job ends TIMED_OUT */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $deadlineAt;

    /** @var DateTime|null When the next check is due; null after the end and for providers that report themselves */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $nextCheckAt;

    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $lastCheckedAt;

    /** @var int|null The checks made so far */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $checkCount = 0;

    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $endedAt;

    /** @var DateTime|null The exactly-once stamp of the report */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $reportedAt;

    /** @var string|null How the end was reported ({@see self::REPORT_KINDS}) */
    #[Choice(choices: self::REPORT_KINDS)]
    #[Length(max: 32)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $reportKind;

    /** @var AgentBackgroundJobOutcome|null The result, collected once after the end */
    public ?AgentBackgroundJobOutcome $outcome;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }

    public function isRunning(): bool
    {
        return ($this->state ?? null) === self::STATE_RUNNING;
    }

    public function hasEnded(): bool
    {
        return in_array($this->state ?? null, self::ENDED_STATES, true);
    }

    public function isReported(): bool
    {
        return ($this->reportedAt ?? null) !== null;
    }

    /**
     * Clears {@see $liveStatus} of a job that has ended: the last reading belongs to the running work, and a terminal
     * state wins over it. Every end clears the column; this covers rows stored before that (an end that left the last
     * reading `RUNNING`) and a job ended in memory. A running job keeps its reading; a job read without the column (a
     * narrowed select) gets none filled in.
     */
    public function clearLiveStatusWhenEnded(): void
    {
        if ($this->hasEnded() && isset($this->liveStatus)) {
            $this->liveStatus = null;
        }
    }

    /** Whether the end wakes the conversation. */
    public function resumesConversation(): bool
    {
        return ($this->delivery ?? null) === self::DELIVERY_RESUME;
    }

    /**
     * Whether the job is still RUNNING more than `$graceSeconds` after its deadline — the reaper would have ended it,
     * so its end is no longer awaited as work that wakes the conversation.
     */
    public function isRunningPastItsDeadline(DateTime $now, int $graceSeconds): bool
    {
        return $this->isRunning() && isset($this->deadlineAt) && $this->deadlineAt->getTimestamp() + $graceSeconds < $now->getTimestamp();
    }

    /** Whether a sub-agent (not the root itself) started the job. */
    public function wasStartedBySubAgent(): bool
    {
        $startedByConversationId = $this->startedByConversationId ?? null;
        $rootConversationId = $this->rootConversationId ?? null;
        return $startedByConversationId !== null && $rootConversationId !== null && $startedByConversationId !== $rootConversationId;
    }

    /** Seconds from the start to the end, or to `$now` while the job has not ended; 0 without a start. */
    public function getRunSeconds(DateTime $now): int
    {
        $startedAt = $this->startedAt ?? null;
        if ($startedAt === null) {
            return 0;
        }
        $until = $this->endedAt ?? null;
        return max(0, ($until ?? $now)->getTimestamp() - $startedAt->getTimestamp());
    }

    /**
     * `#12 «label»`: the number is the argument of `stop_background_job`, so only the texts that offer a stop name a
     * job with it (the status report of `check_delegations`, the answers of `stop_background_job` and `wake_me`). A
     * notice the model may pass on to the owner names the job by {@see buildNameWithoutNumber()}.
     */
    public function buildName(): string
    {
        return '#' . ($this->id ?? '?') . ' ' . $this->buildNameWithoutNumber();
    }

    /**
     * `«label»` — the job as the owner knows it: its label, which carries the provider's own reference
     * (`«site download dl-38 of example.com»`); `«<kind>»` for a job without a label. Never the internal number: the
     * model repeats what a notice says, and the owner knows the job by its label, not by the row's id.
     */
    public function buildNameWithoutNumber(): string
    {
        $label = trim((string)($this->label ?? ''));
        return '«' . ($label !== '' ? $label : (string)($this->kind ?? '')) . '»';
    }

    /**
     * `«label» (95 s)`; a timer that has not rung yet `«label» (rings in 240 s)`; a job that waits for the host
     * `«label» (95 s, waiting for the host)`. Without the number ({@see buildNameWithoutNumber()}): the state note of the
     * model input and the "Still running:" line of a notification.
     */
    public function buildStillRunningName(DateTime $now): string
    {
        $dueAt = $this->dueAt ?? null;
        if ($dueAt !== null && $dueAt->getTimestamp() > $now->getTimestamp()) {
            return $this->buildNameWithoutNumber() . ' (rings in ' . ($dueAt->getTimestamp() - $now->getTimestamp()) . ' s)';
        }
        $runAge = $this->getRunSeconds($now) . ' s';
        if (($this->liveStatus ?? null) === self::LIVE_STATUS_WAITING_FOR_HOST) {
            return $this->buildNameWithoutNumber() . ' (' . $runAge . ', waiting for the host)';
        }
        return $this->buildNameWithoutNumber() . ' (' . $runAge . ')';
    }

    /** The core's sentence of a tool answer whose call goes on in the background as this job. */
    public function buildDetachedAnswerText(int $limitSeconds): string
    {
        return 'Still running in the background as job #' . ($this->id ?? '?') . ' (limit ' . $limitSeconds . ' s). '
            . 'Its result is NOT available yet. Its end wakes you in this conversation by itself, with the result: do not wait '
            . 'for it and do not check on it (no status reads, no wake_me for it). Go on with other work, or end your reply now '
            . 'telling the owner in one sentence that it still runs. Never report it as finished.';
    }
}
