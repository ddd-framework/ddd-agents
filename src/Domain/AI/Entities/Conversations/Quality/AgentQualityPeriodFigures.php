<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Quality;

use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\Date;

/**
 * The counted quality figures of one period. A figure that could not be read is null, never zero.
 *
 * A turn is counted from its terminal record: one per turn an owner started; turns of sub-agents and turns a signal
 * started are not in the population.
 *
 * @phpstan-consistent-constructor
 */
class AgentQualityPeriodFigures extends ValueObject
{
    /**
     * @var string[] The outcomes of a turn that count as "ended in an error": it failed, the agent gave it up, or it
     * was never answered and expired. A turn the owner cancelled or stopped, one a newer message superseded and one
     * that waits for its sub-agents are no errors.
     */
    public const array ERRORED_TURN_OUTCOMES = [
        AIConversationTurnEvent::OUTCOME_FAILED,
        AIConversationTurnEvent::OUTCOME_GAVE_UP,
        AIConversationTurnEvent::OUTCOME_EXPIRED,
    ];

    /** @var Date The first day of the period (inclusive) */
    public Date $fromDay;

    /** @var Date The last day of the period (inclusive) */
    public Date $toDay;

    /** @var int|null Conversations with at least one failed row in the period (an error row, a failed tool call) */
    public ?int $conversationsWithFailureCount = null;

    /** @var int|null Tool calls that ran into their time limit */
    public ?int $toolTimeoutCount = null;

    /** @var int|null Turns that ended in the period */
    public ?int $turnCount = null;

    /** @var int|null Turns that ended answered */
    public ?int $answeredTurnCount = null;

    /** @var int|null Turns that ended without an answer and not by expiry: failed, given up or cancelled */
    public ?int $abortedTurnCount = null;

    /** @var int|null Turns that ended as failed */
    public ?int $failedTurnCount = null;

    /** @var int|null Turns the agent gave up */
    public ?int $gaveUpTurnCount = null;

    /** @var int|null Turns that were cancelled */
    public ?int $cancelledTurnCount = null;

    /** @var int|null Turns that were never answered and expired */
    public ?int $expiredTurnCount = null;

    /** @var int|null Turns that ended in an error: failed, given up or expired ({@see self::ERRORED_TURN_OUTCOMES}) */
    public ?int $erroredTurnCount = null;

    /**
     * @var float|null {@see self::$erroredTurnCount} per {@see self::$turnCount}, 0–1: the share of the turns that
     * ended in an error. Each turn is counted once, by its newest terminal record. Null without a turn.
     */
    public ?float $errorRate = null;

    /**
     * Sets the turn figures from the number of terminal records per outcome.
     *
     * @param array<string, int> $turnCountsByOutcome outcome => terminal records
     * @return void
     */
    public function applyTurnCountsByOutcome(array $turnCountsByOutcome): void
    {
        $this->turnCount = (int)array_sum($turnCountsByOutcome);
        $this->answeredTurnCount = (int)($turnCountsByOutcome[AIConversationTurnEvent::OUTCOME_ANSWERED] ?? 0);
        $this->failedTurnCount = (int)($turnCountsByOutcome[AIConversationTurnEvent::OUTCOME_FAILED] ?? 0);
        $this->gaveUpTurnCount = (int)($turnCountsByOutcome[AIConversationTurnEvent::OUTCOME_GAVE_UP] ?? 0);
        $this->cancelledTurnCount = (int)($turnCountsByOutcome[AIConversationTurnEvent::OUTCOME_CANCELLED] ?? 0);
        $this->expiredTurnCount = (int)($turnCountsByOutcome[AIConversationTurnEvent::OUTCOME_EXPIRED] ?? 0);
        $this->abortedTurnCount = $this->failedTurnCount + $this->gaveUpTurnCount + $this->cancelledTurnCount;
        $this->erroredTurnCount = 0;
        foreach (static::ERRORED_TURN_OUTCOMES as $erroredTurnOutcome) {
            $this->erroredTurnCount += (int)($turnCountsByOutcome[$erroredTurnOutcome] ?? 0);
        }
        $this->errorRate = static::calculateErrorRate($this->erroredTurnCount, $this->turnCount);
    }

    /**
     * The share of the turns that ended in an error.
     *
     * @param int|null $erroredTurnCount turns that ended in an error
     * @param int|null $turnCount turns that ended, the errored ones included
     * @return float|null 0–1; null without a turn
     */
    public static function calculateErrorRate(?int $erroredTurnCount, ?int $turnCount): ?float
    {
        if ($erroredTurnCount === null || $turnCount === null || $turnCount <= 0) {
            return null;
        }
        return round(min(1.0, max(0, $erroredTurnCount) / $turnCount), 4);
    }
}
