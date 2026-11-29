<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Quality;

use DDD\Domain\AI\Entities\Conversations\Metrics\AIConversationMetrics;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The kinds a quality view groups failures by, and how a stored fact becomes one of them. Pure: every method reads
 * the facts it is given (a tool-call row, an error row, a turn-end outcome) and nothing else.
 *
 * A failed tool call is classified by {@see AIConversationMetrics::classifyToolCallFailure()} (the one reading of the
 * refusal flags and the stored result literals) and its kind mapped to a kind of this list.
 *
 * @phpstan-consistent-constructor
 */
class AgentQualityFailureKind extends ValueObject
{
    /** @var string A tool ran into its execution time limit */
    public const string TOOL_TIMEOUT = 'TOOL_TIMEOUT';

    /** @var string A tool refused the arguments the model sent */
    public const string INVALID_ARGUMENTS = 'INVALID_ARGUMENTS';

    /** @var string A gate refused the call before the tool ran (a right, a mandate, a confirmation) */
    public const string REFUSED_BY_GATE = 'REFUSED_BY_GATE';

    /** @var string The loop refused or aborted a call the model repeated */
    public const string REPEATED_CALL = 'REPEATED_CALL';

    /** @var string A tool failed for another reason (an exception, an external service, a write without effect) */
    public const string TOOL_ERROR = 'TOOL_ERROR';

    /** @var string The model call itself failed at the provider; the group carries the error code when one is known */
    public const string MODEL_ERROR = 'MODEL_ERROR';

    /** @var string The run stopped on a stored error other than a model error (a budget, a scope, a step limit); the group carries its code when the row has one */
    public const string RUN_ERROR = 'RUN_ERROR';

    /** @var string A conversation is still marked as running long after its last heartbeat */
    public const string RUN_STUCK = 'RUN_STUCK';

    /** @var string A turn ended because the agent gave up */
    public const string TURN_GAVE_UP = 'TURN_GAVE_UP';

    /** @var string A turn ended as failed */
    public const string TURN_FAILED = 'TURN_FAILED';

    /** @var string A turn was never answered and expired */
    public const string TURN_EXPIRED = 'TURN_EXPIRED';

    /** @var string[] Every kind, in the order a view lists them when counts are equal */
    public const array KINDS = [
        self::TOOL_TIMEOUT,
        self::INVALID_ARGUMENTS,
        self::REFUSED_BY_GATE,
        self::MODEL_ERROR,
        self::RUN_STUCK,
        self::TURN_GAVE_UP,
        self::TURN_FAILED,
        self::TURN_EXPIRED,
        self::RUN_ERROR,
        self::REPEATED_CALL,
        self::TOOL_ERROR,
    ];

    /** @var string The start of the text of an error row a failed model call writes */
    public const string MODEL_ERROR_TEXT_PREFIX = 'Model call failed';

    /**
     * The kind of a tool-call row, or null when the row is no failure. The row carries the facts
     * {@see AIConversationMetrics::classifyToolCallFailure()} reads: `dupRefused`, `gateRefused`, `refusedFlag`,
     * `toolStatus`, `resultHead`.
     *
     * @param array<string, mixed> $toolCallRow
     * @return string|null
     */
    public static function ofToolCallRow(array $toolCallRow): ?string
    {
        return match (AIConversationMetrics::classifyToolCallFailure($toolCallRow)) {
            null => null,
            AIConversationMetrics::FAILURE_KIND_TIMEOUT => self::TOOL_TIMEOUT,
            AIConversationMetrics::FAILURE_KIND_VALIDATION => self::INVALID_ARGUMENTS,
            AIConversationMetrics::FAILURE_KIND_GATE_REFUSAL => self::REFUSED_BY_GATE,
            AIConversationMetrics::FAILURE_KIND_LOOP_ABORT, AIConversationMetrics::FAILURE_KIND_REPEAT_CORRECTIVE => self::REPEATED_CALL,
            default => self::TOOL_ERROR,
        };
    }

    /**
     * The kind of an error row: a model error when its text says the model call failed, else a run error.
     *
     * @param string|null $errorTextHead the start of the row's text
     * @return string
     */
    public static function ofErrorRow(?string $errorTextHead): string
    {
        return str_starts_with(ltrim((string)$errorTextHead), self::MODEL_ERROR_TEXT_PREFIX) ? self::MODEL_ERROR : self::RUN_ERROR;
    }

    /**
     * The code an error row is grouped by: its stored code when it has one; for a model error the HTTP status the
     * provider answered (the first 4xx or 5xx number in the text) or the provider's status word
     * (`INVALID_ARGUMENT`, `RESOURCE_EXHAUSTED`); null when the row names neither.
     *
     * @param string|null $storedErrorCode the stable code the row was written with
     * @param string|null $errorTextHead the start of the row's text
     * @return string|null
     */
    public static function findErrorCodeOfErrorRow(?string $storedErrorCode, ?string $errorTextHead): ?string
    {
        $storedErrorCode = trim((string)$storedErrorCode);
        if ($storedErrorCode !== '') {
            return $storedErrorCode;
        }
        $errorTextHead = (string)$errorTextHead;
        if (static::ofErrorRow($errorTextHead) !== self::MODEL_ERROR) {
            return null;
        }
        if (preg_match('/(?<![\d.])([45]\d{2})(?![\d.])/', $errorTextHead, $httpStatusMatch)) {
            return $httpStatusMatch[1];
        }
        if (preg_match('/\b([A-Z]{3,}(?:_[A-Z]+)+)\b/', $errorTextHead, $statusWordMatch)) {
            return $statusWordMatch[1];
        }
        return null;
    }

    /**
     * The kind of a turn that ended with the given outcome, or null when the outcome is no failure (answered,
     * cancelled by its owner, superseded by a newer message, waiting for sub-agents).
     *
     * @param string|null $turnEndOutcome
     * @return string|null
     */
    public static function ofTurnEndOutcome(?string $turnEndOutcome): ?string
    {
        return match ($turnEndOutcome) {
            AIConversationTurnEvent::OUTCOME_GAVE_UP => self::TURN_GAVE_UP,
            AIConversationTurnEvent::OUTCOME_FAILED => self::TURN_FAILED,
            AIConversationTurnEvent::OUTCOME_EXPIRED => self::TURN_EXPIRED,
            default => null,
        };
    }
}
