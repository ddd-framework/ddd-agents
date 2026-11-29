<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The metrics strip above the list of inspected conversations: each figure for the period and for the period of equal
 * length right before. The figures cover the root conversations the filters select, with their trees.
 */
class AgentInspectMetrics extends ValueObject
{
    /** @var string The cost of the selected conversations' trees, over their whole life (a narrowed list) */
    public const string COST_SOURCE_CONVERSATION_TREES = 'CONVERSATION_TREES';

    /** @var DateTime|null The start of the period */
    public ?DateTime $activeFrom = null;

    /** @var DateTime|null The end of the period */
    public ?DateTime $activeUntil = null;

    /** @var DateTime|null The start of the period before */
    public ?DateTime $previousActiveFrom = null;

    /** @var DateTime|null The end of the period before */
    public ?DateTime $previousActiveUntil = null;

    /** @var AgentInspectMetric Conversations */
    public AgentInspectMetric $conversationCount;

    /**
     * @var AgentInspectMetric The cost: without a narrowing filter the one cost figure of the period
     * ({@see \DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelStatisticsService::findPeriodCost()},
     * the figure of the control-panel statistics); with one, what the selected conversations' trees cost, overhead
     * included (USD). {@see self::$costSource} says which.
     */
    public AgentInspectMetric $costInUSD;

    /** @var string|null Where the cost comes from: {@see self::COST_SOURCE_CONVERSATION_TREES}, or the source of the period cost (`USAGE_LOG`, `MESSAGE_ROWS`) */
    public ?string $costSource = null;

    /** @var Date|null The first day the source of the cost holds data for; null when unknown or for the conversation trees */
    public ?Date $costDataAvailableFrom = null;

    /** @var AgentInspectMetric The cost per conversation (USD) */
    public AgentInspectMetric $averageCostInUSD;

    /** @var AgentInspectMetric Conversations with a failed run, a failed tool call or an error row */
    public AgentInspectMetric $conversationWithErrorsCount;

    /** @var AgentInspectMetric The share of the input tokens the provider served from its cache, 0–100 */
    public AgentInspectMetric $cacheHitPercent;

    /** @var AgentInspectMetric The median time from an owner's message to its answer, in seconds (answered turns only) */
    public AgentInspectMetric $medianAnswerSeconds;

    public function __construct()
    {
        parent::__construct();
        $this->conversationCount = new AgentInspectMetric();
        $this->costInUSD = new AgentInspectMetric();
        $this->averageCostInUSD = new AgentInspectMetric();
        $this->conversationWithErrorsCount = new AgentInspectMetric();
        $this->cacheHitPercent = new AgentInspectMetric();
        $this->medianAnswerSeconds = new AgentInspectMetric();
    }
}
