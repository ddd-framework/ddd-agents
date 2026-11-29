<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityPeriodFigures;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\Date;

/**
 * The totals of one period behind the key figures of the control panel: conversations, active accounts, cost, cost
 * per conversation, error rate and the runs of schedules. The statistics carry them for the asked range and for the
 * range of equal length right before, so a key figure can show how it moved.
 *
 * Every figure counts the same conversations ({@see AgentConversationPopulation}). A figure that could not be read
 * stays null.
 *
 * @phpstan-consistent-constructor
 */
class AgentControlPanelPeriodTotals extends ValueObject
{
    /** @var Date The first day of the period (inclusive) */
    public Date $fromDay;

    /** @var Date The last day of the period (inclusive) */
    public Date $toDay;

    /** @var int|null Conversations started in the period; the conversations of sub-agents are left out */
    public ?int $conversationCount = null;

    /** @var int|null Distinct accounts that sent at least one message in the period */
    public ?int $activeAccountCount = null;

    /** @var int|null Distinct accounts that sent at least one message in the 7 days up to and including the last day */
    public ?int $weeklyActiveAccounts = null;

    /** @var int|null Distinct accounts that sent at least one message in the 30 days up to and including the last day */
    public ?int $monthlyActiveAccounts = null;

    /**
     * @var float|null The cost of the period in USD. From the application's usage log when it supplies one: every
     * booking of the agent the log holds for the period. Else from the message rows written in the period: the cost
     * of each model step plus what its tool call booked while it ran; cost booked outside the message rows (decision
     * calls, summaries, a call's audio) is then missing. Null without either.
     */
    public ?float $costInUSD = null;

    /**
     * @var float|null {@see self::$costInUSD} per {@see self::$conversationCount}: the cost booked in the period per
     * conversation started in it. Null without a cost or without a conversation.
     */
    public ?float $costPerConversationInUSD = null;

    /** @var string|null Where {@see self::$costInUSD} comes from: a COST_SOURCE_* constant of {@see AgentControlPanelStatistics}; null without a cost */
    public ?string $costSource = null;

    /** @var int|null Turns that ended in the period, counted by the newest terminal record of each turn */
    public ?int $turnCount = null;

    /** @var int|null Of those, the turns that ended in an error: failed, given up or expired */
    public ?int $erroredTurnCount = null;

    /** @var float|null {@see self::$erroredTurnCount} per {@see self::$turnCount}, 0–1; null without a turn */
    public ?float $errorRate = null;

    /** @var int|null Runs of schedules started in the period (root conversations with a schedule) */
    public ?int $scheduledRunCount = null;

    /**
     * The totals of a period, still without figures.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return static
     */
    public static function forRange(AgentControlPanelRange $agentControlPanelRange): static
    {
        $agentControlPanelPeriodTotals = new static();
        $agentControlPanelPeriodTotals->fromDay = $agentControlPanelRange->fromDay;
        $agentControlPanelPeriodTotals->toDay = $agentControlPanelRange->toDay;
        return $agentControlPanelPeriodTotals;
    }

    /**
     * Sets the cost and, with the conversations already set, the cost per conversation.
     *
     * @param float|null $costInUSD
     * @param string|null $costSource
     * @return void
     */
    public function applyCost(?float $costInUSD, ?string $costSource): void
    {
        $this->costInUSD = $costInUSD !== null ? round($costInUSD, 6) : null;
        $this->costSource = $costInUSD !== null ? $costSource : null;
        $this->costPerConversationInUSD = $costInUSD !== null && $this->conversationCount !== null && $this->conversationCount > 0
            ? round($costInUSD / $this->conversationCount, 6)
            : null;
    }

    /**
     * Sets the turn figures from the number of terminal records per outcome, by the rule of the quality figures
     * ({@see AgentQualityPeriodFigures::applyTurnCountsByOutcome()}). A period without a turn keeps null: there is no
     * rate to show.
     *
     * @param array<string, int> $turnCountsByOutcome outcome => turns
     * @return void
     */
    public function applyTurnCountsByOutcome(array $turnCountsByOutcome): void
    {
        $agentQualityPeriodFigures = new AgentQualityPeriodFigures();
        $agentQualityPeriodFigures->applyTurnCountsByOutcome($turnCountsByOutcome);
        if (($agentQualityPeriodFigures->turnCount ?? 0) <= 0) {
            $this->turnCount = null;
            $this->erroredTurnCount = null;
            $this->errorRate = null;
            return;
        }
        $this->turnCount = $agentQualityPeriodFigures->turnCount;
        $this->erroredTurnCount = $agentQualityPeriodFigures->erroredTurnCount;
        $this->errorRate = $agentQualityPeriodFigures->errorRate;
    }
}
