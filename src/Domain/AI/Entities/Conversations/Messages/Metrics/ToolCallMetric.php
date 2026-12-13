<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Metrics;

use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeText;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One measured fact of a tool call, as a whole number a turn can add up: a count, milliseconds, or a flag as 0 / 1
 * (key `<package>.<name>`). A tool reports it through its call context
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::reportMetric()}); the loop stores it on
 * the call ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$metrics}). Summed over a turn
 * ({@see ToolCallMetrics::addSummed()}), `$value` is the total and `$callCount` the calls that reported the metric.
 *
 * @phpstan-consistent-constructor
 */
class ToolCallMetric extends ValueObject
{
    /** @var string The metric's key: the reporting package's prefix and a name (`<package>.<name>`) */
    public string $metricKey = '';

    /** @var int The value: a count, milliseconds, or 0 / 1 for a flag; over a turn the sum */
    public int $value = 0;

    /** @var int The calls the value comes from: 1 on a call, the reporting calls over a turn */
    public int $callCount = 1;

    /** A metric of one call; null for a key that is no valid key ({@see ToolCallOutcomeText::normalizeKey()}) */
    public static function of(string $metricKey, int $value, int $callCount = 1): ?static
    {
        $normalizedMetricKey = ToolCallOutcomeText::normalizeKey($metricKey);
        if ($normalizedMetricKey === null) {
            return null;
        }
        $toolCallMetric = new static();
        $toolCallMetric->metricKey = $normalizedMetricKey;
        $toolCallMetric->value = $value;
        $toolCallMetric->callCount = max(0, $callCount);
        return $toolCallMetric;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->metricKey);
    }
}
