<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\WriteToolCalls;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls\DBAgentWriteToolCall;
use DDD\Domain\AI\Services\Conversations\WriteToolCalls\AgentWriteToolCallsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * The audit of writing tool calls: one row per finished call of an admin-audience tool that writes or deletes (a tool
 * that declares no effect counts as a write), written by the tool executor's hook
 * ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::recordAdminAudienceToolCallWithCallContext()}) for a
 * refused and a failed call too, never by a tool. A read leaves no row. The time of the call is `created`. Switched on by
 * `AI.writeToolCallAudit.enabled` (off by default; the table must exist first).
 *
 * The stored conversation is evidence but no audit: it can be purged. Read rights ({@see DBAgentWriteToolCall}): a
 * reader of every agent row reads every row, any other account the rows of its own calls. No account writes a row
 * through the entity layer: the one writer is {@see AgentWriteToolCallsService::recordFinishedCall()}.
 *
 * @method static AgentWriteToolCallsService getService()
 * @method static DBAgentWriteToolCall getRepoClassInstance(string $repoType = null)
 */
#[QueryOptions]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentWriteToolCall::class)]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['accountId', 'toolName'])]
class AgentWriteToolCall extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string The call wrote (or deleted) something */
    public const string OUTCOME_APPLIED = 'APPLIED';

    /** @var string The call completed and wrote nothing (its result declares `applied: false`) */
    public const string OUTCOME_NO_CHANGE = 'NO_CHANGE';

    /** @var string The call was refused before anything was written (an invalid value, an unknown record, a gate) */
    public const string OUTCOME_REFUSED = 'REFUSED';

    /** @var string The call ended in an internal error; what was written before it is not known from this row */
    public const string OUTCOME_FAILED = 'FAILED';

    public const array OUTCOMES = [self::OUTCOME_APPLIED, self::OUTCOME_NO_CHANGE, self::OUTCOME_REFUSED, self::OUTCOME_FAILED];

    /** @var int The longest stored arguments summary */
    public const int ARGUMENTS_SUMMARY_MAX_LENGTH = 2000;

    /** @var int A text argument longer than this is stored as its length only (texts are not part of the audit) */
    public const int ARGUMENT_TEXT_MAX_LENGTH = 120;

    /** @var int The longest stored reason */
    public const int REASON_MAX_LENGTH = 500;

    /** @var string The argument that carries the operator's reason of a tool that asks first */
    public const string REASON_ARGUMENT_NAME = 'reason';

    /** @var int|null The account the call ran for */
    #[NotNull]
    public ?int $accountId;

    /** @var string|null The name of the tool */
    #[NotNull]
    #[Length(max: 128)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $toolName;

    /** @var string|null The declared effect of the tool: WRITE or DELETE */
    #[NotNull]
    #[Choice(choices: [MCPToolEffect::WRITE, MCPToolEffect::DELETE])]
    #[Length(max: 16)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $effect;

    /** @var string|null The arguments as JSON, shortened: a long text as its length, the whole cut to 2,000 characters */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $argumentsSummary;

    /** @var string|null What the call did: APPLIED, NO_CHANGE, REFUSED or FAILED */
    #[NotNull]
    #[Choice(choices: self::OUTCOMES)]
    #[Length(max: 16)]
    public ?string $outcome;

    /** @var int|null The agent conversation the call ran in; none for a call outside a conversation (console, HTTP) */
    public ?int $conversationId;

    /** @var int|null How long the call took, in milliseconds */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $durationMs;

    /** @var string|null The operator's reason, in the operator's words (the `reason` argument of a tool that asks first) */
    #[Length(max: self::REASON_MAX_LENGTH)]
    // TEXT: the stored form of a private conversation (encoded) is longer than the plain text the length allows
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $reason;

    /** @var string|null The class of the exception a failed call ended with */
    #[Length(max: 191)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $errorClass;

    /**
     * The row of one finished call.
     *
     * @param int $accountId
     * @param string $toolName
     * @param string $effect MCPToolEffect::WRITE or MCPToolEffect::DELETE
     * @param mixed[] $arguments The arguments as the caller sent them
     * @param string $outcome One of OUTCOME_*
     * @param int|null $conversationId
     * @param int $durationMs
     * @param string|null $errorClass
     * @return static
     */
    public static function forFinishedCall(
        int $accountId,
        string $toolName,
        string $effect,
        array $arguments,
        string $outcome,
        ?int $conversationId,
        int $durationMs,
        ?string $errorClass
    ): static {
        $agentWriteToolCall = static::newInstance();
        $agentWriteToolCall->accountId = $accountId;
        $agentWriteToolCall->toolName = mb_substr($toolName, 0, 128);
        $agentWriteToolCall->effect = $effect;
        $agentWriteToolCall->argumentsSummary = static::summarizeArguments($arguments);
        $agentWriteToolCall->outcome = $outcome;
        $agentWriteToolCall->conversationId = $conversationId;
        $agentWriteToolCall->durationMs = $durationMs;
        $reason = $arguments[static::REASON_ARGUMENT_NAME] ?? null;
        $agentWriteToolCall->reason = is_string($reason) && trim($reason) !== '' ? mb_substr(trim($reason), 0, static::REASON_MAX_LENGTH) : null;
        $agentWriteToolCall->errorClass = $errorClass !== null ? mb_substr($errorClass, 0, 191) : null;
        return $agentWriteToolCall;
    }

    /**
     * The arguments of a call as the audit stores them: JSON with every text longer than
     * {@see self::ARGUMENT_TEXT_MAX_LENGTH} replaced by its length (also inside lists), the whole cut to
     * {@see self::ARGUMENTS_SUMMARY_MAX_LENGTH} characters.
     *
     * @param mixed[] $arguments
     * @return string
     */
    public static function summarizeArguments(array $arguments): string
    {
        $argumentsJson = (string)json_encode(static::shortenArgumentTexts($arguments), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return mb_substr($argumentsJson, 0, static::ARGUMENTS_SUMMARY_MAX_LENGTH);
    }

    /**
     * @param mixed[] $arguments
     * @return mixed[]
     */
    protected static function shortenArgumentTexts(array $arguments): array
    {
        $shortenedArguments = [];
        foreach ($arguments as $argumentName => $argumentValue) {
            if (is_array($argumentValue)) {
                $shortenedArguments[$argumentName] = static::shortenArgumentTexts($argumentValue);
                continue;
            }
            if (is_string($argumentValue) && mb_strlen($argumentValue) > static::ARGUMENT_TEXT_MAX_LENGTH) {
                $shortenedArguments[$argumentName] = '<text, ' . mb_strlen($argumentValue) . ' characters>';
                continue;
            }
            $shortenedArguments[$argumentName] = $argumentValue;
        }
        return $shortenedArguments;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
