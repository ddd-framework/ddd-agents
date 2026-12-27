<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCall;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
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
 * The data of ONE tool call that runs as a background job (`tool.call`, {@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolRunsAsBackgroundJob}),
 * beside its generic job row ({@see AgentBackgroundJob}, one row each, cascaded with it). The turn writes it when the
 * gates passed ({@see $gatePass}, the anchors of the call), the worker claims the execution and stores the complete
 * outcome ({@see $outcomeToolCall}); one conditional UPDATE decides whether the turn still waits for it
 * ({@see self::DELIVERY_ATTACHED}: the turn takes the outcome into its own row) or detached from it
 * ({@see self::DELIVERY_DETACHED}: the outcome follows the job's notification as a row of its own, stamped exactly once
 * by {@see $resultAppendedAt}). The worker never writes a message row.
 *
 * Written only by {@see AgentToolCallBackgroundJobsService} with the rights lifted or by atomic SQL; read under the read
 * rights of the conversation's account ({@see $accountId}, no join), as the job.
 *
 * @method static AgentToolCallBackgroundJobsService getService()
 * @method static DBAgentBackgroundToolCall getRepoClassInstance(string $repoType = null)
 */
// the turn's appending of results and the duplicate-call question: the rows of a root
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['rootConversationId', 'resultAppendedAt'])]
// reaper: an outcome a dead turn left lying
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['deliveryMode', 'endedAt'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentBackgroundToolCall::class)]
class AgentBackgroundToolCall extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string The turn waits for the outcome inside the detach window and takes it into its own row */
    public const string DELIVERY_ATTACHED = 'ATTACHED';

    /** @var string The turn went on: the outcome follows the job's notification as a row of its own */
    public const string DELIVERY_DETACHED = 'DETACHED';

    /** @var string[] Every delivery mode */
    public const array DELIVERY_MODES = [self::DELIVERY_ATTACHED, self::DELIVERY_DETACHED];

    /** @var int|null The generic job of the call; one row per job */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_UNIQUE)]
    public ?int $agentBackgroundJobId;

    #[LazyLoad(repoType: LazyLoadRepo::DB)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AgentBackgroundJob $agentBackgroundJob;

    /** @var int|null The root of the delegation tree (the job's); no foreign key (the job's cascade removes the row), unsigned like the id it names */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    #[DatabaseColumn(isUnsigned: true)]
    public ?int $rootConversationId;

    /** @var int|null The account that owns the conversation (copied for the read rights) */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $accountId;

    /** @var int|null The turn's tool-call row of the call: only the turn writes it */
    #[NotNull]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    #[DatabaseColumn(isUnsigned: true)]
    public ?int $toolCallMessageId;

    /** @var string|null The tool (with {@see $argumentsHash} the duplicate-call question) */
    #[NotNull]
    #[Length(max: 128)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $toolName;

    /** @var string|null md5 of the call's arguments as the model wrote them ({@see ToolCall::argumentsAsJson()}); a keyed hash in a private conversation */
    #[NotNull]
    #[Length(max: 32)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $argumentsHash;

    /** @var int|null The owner message the call answered: the worker builds the provenance from it, not from later rows */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    #[DatabaseColumn(isUnsigned: true)]
    public ?int $sourceUserMessageId;

    /** @var int|null The row whose loaded skills the call saw: the worker resolves the tool's package from it */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    #[DatabaseColumn(isUnsigned: true)]
    public ?int $loadedCapabilitiesMessageId;

    /** @var MCPToolGatePass|null What the gates in the turn left for the body */
    public ?MCPToolGatePass $gatePass;

    /** @var string|null {@see self::DELIVERY_MODES} */
    #[NotNull]
    #[Choice(choices: self::DELIVERY_MODES)]
    #[Length(max: 16)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $deliveryMode;

    /** @var DateTime|null When a worker claimed the execution (exactly once: a redelivery after a dead worker finds it set) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $executionStartedAt;

    /** @var DateTime|null When the turn detached from the call */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $detachedAt;

    /** @var DateTime|null When the worker stored the outcome */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $endedAt;

    /** @var DateTime|null When the job was stopped (a worker that has not claimed yet runs nothing; a later outcome is dropped) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $cancelledAt;

    /** @var ToolCall|null The complete outcome of the worker's execution */
    public ?ToolCall $outcomeToolCall;

    /** @var DateTime|null The exactly-once stamp of the result row after the notification */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $resultAppendedAt;

    /** @var int|null The result row ({@see ToolCall::$isBackgroundJobResult}) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    #[DatabaseColumn(isUnsigned: true)]
    public ?int $resultMessageId;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }

    public function isDetached(): bool
    {
        return ($this->deliveryMode ?? null) === self::DELIVERY_DETACHED;
    }

    public function hasOutcome(): bool
    {
        return ($this->outcomeToolCall ?? null) instanceof ToolCall;
    }

    public function isCancelled(): bool
    {
        return ($this->cancelledAt ?? null) !== null;
    }

    /** Seconds the worker ran: from the claim to the stored outcome, or to `$now` while it runs; 0 before the claim. */
    public function getRunSeconds(DateTime $now): int
    {
        $executionStartedAt = $this->executionStartedAt ?? null;
        if ($executionStartedAt === null) {
            return 0;
        }
        $endedAt = $this->endedAt ?? null;
        return max(0, ($endedAt ?? $now)->getTimestamp() - $executionStartedAt->getTimestamp());
    }
}
