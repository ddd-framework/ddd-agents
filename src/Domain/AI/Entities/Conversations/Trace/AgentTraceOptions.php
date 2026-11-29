<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a read of the turn trace asks for ({@see \DDD\Domain\AI\Services\Conversations\Trace\AgentConversationTraceService::buildTurnTraces()}):
 * the detail level and the window of turns. The level is decided by the server (a controller hook), never taken from a
 * client as it is: a caller may lower it, never raise it.
 *
 * @phpstan-consistent-constructor
 */
class AgentTraceOptions extends ValueObject
{
    /** @var string Steps as the owner of the conversation may see them: kind, line, tool, status, duration, references, summaries. */
    public const string DETAIL_LEVEL_STEPS = 'STEPS';

    /** @var string Everything of STEPS plus arguments, results, model calls, tokens, cost, loaded skills, decisions and signals. */
    public const string DETAIL_LEVEL_DEBUG = 'DEBUG';

    /** @var string[] The detail levels */
    public const array DETAIL_LEVELS = [self::DETAIL_LEVEL_STEPS, self::DETAIL_LEVEL_DEBUG];

    /** @var string A page read: the newest {@see $limit} turns (neither {@see $fromTurnNumber} nor {@see $afterMessageIndex} is set) */
    public const string WINDOW_MODE_NEWEST = 'NEWEST';

    /** @var string A page read: {@see $limit} turns from {@see $fromTurnNumber} on */
    public const string WINDOW_MODE_FROM_TURN = 'FROM_TURN';

    /** @var string A follow-up read: every turn that holds a row after {@see $afterMessageIndex}, through the newest turn; no page */
    public const string WINDOW_MODE_FOLLOW_UP = 'FOLLOW_UP';

    /** @var int Turns of one read when the caller names no limit */
    public const int DEFAULT_TURN_LIMIT = 20;

    /** @var int Turns of one read at most */
    public const int MAX_TURN_LIMIT = 100;

    /** @var string One of the DETAIL_LEVEL_* constants */
    public string $detailLevel = self::DETAIL_LEVEL_STEPS;

    /**
     * @var int|null The first turn of the window (turns are numbered from 1, oldest first); null = the newest
     *     {@see $limit} turns.
     */
    public ?int $fromTurnNumber = null;

    /** @var int|null Turns of the window; null = {@see self::DEFAULT_TURN_LIMIT} */
    public ?int $limit = null;

    /**
     * @var int|null Only the turns that hold a row after this position (`indexInConversation`), each of them whole:
     *     the read of a client that follows a running turn. Wins over {@see $fromTurnNumber} and {@see $limit}.
     */
    public ?int $afterMessageIndex = null;

    /** @var bool Whether rows an admin truncated are part of the trace (marked as such); an admin read only */
    public bool $includeTruncated = false;

    /**
     * @param string $detailLevel one of the DETAIL_LEVEL_* constants; any other value reads as STEPS
     * @param int|null $fromTurnNumber
     * @param int|null $limit
     * @param int|null $afterMessageIndex
     * @param bool $includeTruncated
     * @return static
     */
    public static function of(
        string $detailLevel = self::DETAIL_LEVEL_STEPS,
        ?int $fromTurnNumber = null,
        ?int $limit = null,
        ?int $afterMessageIndex = null,
        bool $includeTruncated = false
    ): static {
        $agentTraceOptions = new static();
        $agentTraceOptions->detailLevel = in_array($detailLevel, self::DETAIL_LEVELS, true) ? $detailLevel : self::DETAIL_LEVEL_STEPS;
        $agentTraceOptions->fromTurnNumber = $fromTurnNumber !== null && $fromTurnNumber > 0 ? $fromTurnNumber : null;
        $agentTraceOptions->limit = $limit !== null && $limit > 0 ? min($limit, self::MAX_TURN_LIMIT) : null;
        $agentTraceOptions->afterMessageIndex = $afterMessageIndex;
        $agentTraceOptions->includeTruncated = $includeTruncated;
        return $agentTraceOptions;
    }

    /** @return bool Whether the DEBUG fields are built */
    public function isDebug(): bool
    {
        return $this->detailLevel === self::DETAIL_LEVEL_DEBUG;
    }

    /** @return string How the window is asked for: one of the WINDOW_MODE_* constants ({@see $afterMessageIndex} wins over {@see $fromTurnNumber}) */
    public function getWindowMode(): string
    {
        if ($this->afterMessageIndex !== null) {
            return self::WINDOW_MODE_FOLLOW_UP;
        }
        return $this->fromTurnNumber !== null ? self::WINDOW_MODE_FROM_TURN : self::WINDOW_MODE_NEWEST;
    }

    /** @return int The turns of one window */
    public function getTurnLimit(): int
    {
        return $this->limit ?? self::DEFAULT_TURN_LIMIT;
    }

    /**
     * The level a caller gets who asks for `$requestedDetailLevel` while the server allows `$allowedDetailLevel`: the
     * requested one when it is not above the allowed one, else the allowed one.
     *
     * @param string|null $requestedDetailLevel null = whatever is allowed
     * @param string $allowedDetailLevel
     * @return string
     */
    public static function resolveDetailLevel(?string $requestedDetailLevel, string $allowedDetailLevel): string
    {
        if ($allowedDetailLevel !== self::DETAIL_LEVEL_DEBUG) {
            return self::DETAIL_LEVEL_STEPS;
        }
        return $requestedDetailLevel === self::DETAIL_LEVEL_STEPS ? self::DETAIL_LEVEL_STEPS : self::DETAIL_LEVEL_DEBUG;
    }
}
