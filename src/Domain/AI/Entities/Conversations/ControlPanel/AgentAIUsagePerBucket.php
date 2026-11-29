<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\Common\Entities\Charts\DateValueSequence;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\Date;

/**
 * The AI usage trend of the agent control panel: tokens and cost per time bucket (calendar day, or ISO week keyed by
 * its Monday — the statistics' granularity), as chart-ready {@see DateValueSequence}s over the same bucket axis. The
 * application supplies it from its usage log (individual calls only, so no cost is counted twice); what it counts —
 * which calls, which accounts — is the application's rule, and it should be the population of the statistics it
 * stands in ({@see AgentConversationPopulation}: the environment of the process, evaluation runs left out).
 *
 * The cached-token sequences are empty when the application's usage log does not book them; `inputTokensPerBucket`
 * counts every input token, the cached ones included.
 */
class AgentAIUsagePerBucket extends ValueObject
{
    /** @var DateValueSequence Input tokens summed per bucket. */
    public DateValueSequence $inputTokensPerBucket;

    /** @var DateValueSequence Output tokens summed per bucket. */
    public DateValueSequence $outputTokensPerBucket;

    /** @var DateValueSequence Cost in USD summed per bucket. */
    public DateValueSequence $costInUSDPerBucket;

    /** @var DateValueSequence Of the input tokens, the ones read from the provider's prompt cache, summed per bucket; empty when the usage log does not book them. */
    public DateValueSequence $cachedInputTokensPerBucket;

    /** @var DateValueSequence Input tokens written into the provider's prompt cache, summed per bucket; empty when the usage log does not book them. */
    public DateValueSequence $cacheWriteTokensPerBucket;

    /** @var Date|null The day of the first booking of the usage log, whatever it booked: before it the log holds no cost. Null when the application does not name it. */
    public ?Date $dataAvailableFrom = null;

    /**
     * @var bool Set by an application that answers from its usage log, also when the log holds nothing for the asked
     * range: its figures are then the cost source of the statistics, and the package reads no cost from the message
     * rows.
     */
    public bool $isFromUsageLog = false;

    public function __construct()
    {
        $this->inputTokensPerBucket = new DateValueSequence(AgentControlPanelStatistics::METRIC_INPUT_TOKENS);
        $this->outputTokensPerBucket = new DateValueSequence(AgentControlPanelStatistics::METRIC_OUTPUT_TOKENS);
        $this->costInUSDPerBucket = new DateValueSequence(AgentControlPanelStatistics::METRIC_COST_IN_USD);
        $this->cachedInputTokensPerBucket = new DateValueSequence(AgentControlPanelStatistics::METRIC_CACHED_INPUT_TOKENS);
        $this->cacheWriteTokensPerBucket = new DateValueSequence(AgentControlPanelStatistics::METRIC_CACHE_WRITE_TOKENS);
        parent::__construct();
    }

    /**
     * Whether the application supplied the usage: it says so ({@see self::$isFromUsageLog}), or it filled a sequence.
     *
     * @return bool
     */
    public function isSuppliedByTheApplication(): bool
    {
        return $this->isFromUsageLog
            || $this->costInUSDPerBucket->count() > 0
            || $this->inputTokensPerBucket->count() > 0
            || $this->outputTokensPerBucket->count() > 0;
    }

    /** @return float The cost of the range in USD: the sum of the buckets */
    public function getTotalCostInUSD(): float
    {
        $totalCostInUSD = 0.0;
        foreach ($this->costInUSDPerBucket->getElements() as $dateValue) {
            $totalCostInUSD += (float)($dateValue->y ?? 0);
        }
        return $totalCostInUSD;
    }
}
