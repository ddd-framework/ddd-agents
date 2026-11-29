<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\Common\Entities\Charts\DateValueSequence;

/**
 * The agent's cost per time bucket apart for the three ways a conversation starts: a chat, a run of a schedule, a
 * phone call. Three chart-ready sequences over the bucket axis of the statistics they belong to
 * ({@see AgentControlPanelStatistics::$granularity}).
 *
 * Without figures of the application the sequences hold what the conversations' message rows booked (model steps and
 * tool executions); cost booked outside the message rows — a phone call's audio, decision calls, summaries — is then
 * missing, and {@see self::$isFromMessageRows} says so.
 */
class AgentCostPerBucketByOrigin extends ValueObject
{
    /** @var string Metric name: cost in USD of chat conversations per bucket */
    public const string METRIC_CHAT_COST_IN_USD = 'CHAT_COST_IN_USD';

    /** @var string Metric name: cost in USD of the runs of schedules per bucket */
    public const string METRIC_SCHEDULED_RUN_COST_IN_USD = 'SCHEDULED_RUN_COST_IN_USD';

    /** @var string Metric name: cost in USD of phone calls per bucket */
    public const string METRIC_VOICE_COST_IN_USD = 'VOICE_COST_IN_USD';

    /** @var DateValueSequence Cost in USD of chat conversations per bucket */
    public DateValueSequence $chatCostInUSDPerBucket;

    /** @var DateValueSequence Cost in USD of the runs of schedules per bucket */
    public DateValueSequence $scheduledRunCostInUSDPerBucket;

    /** @var DateValueSequence Cost in USD of phone calls per bucket */
    public DateValueSequence $voiceCostInUSDPerBucket;

    /** @var bool True when the figures are the sums of the conversations' message rows, false when the application supplied them */
    public bool $isFromMessageRows = false;

    public function __construct()
    {
        $this->chatCostInUSDPerBucket = new DateValueSequence(self::METRIC_CHAT_COST_IN_USD);
        $this->scheduledRunCostInUSDPerBucket = new DateValueSequence(self::METRIC_SCHEDULED_RUN_COST_IN_USD);
        $this->voiceCostInUSDPerBucket = new DateValueSequence(self::METRIC_VOICE_COST_IN_USD);
        parent::__construct();
    }
}
