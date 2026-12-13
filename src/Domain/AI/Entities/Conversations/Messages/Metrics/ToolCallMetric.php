<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Metrics;

use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeText;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One measured fact of a tool call, as a whole number of zero or more a turn can add up: a count, milliseconds, or a
 * flag as 0 / 1 (key `<package>.<name>`). A tool reports it through its call context
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::reportMetric()}); the loop stores it on
 * the call ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$metrics}). Summed over a turn
 * ({@see ToolCallMetrics::addSummed()}), `$value` is the total and {@see getCallCount()} the calls that reported it.
 *
 * @phpstan-consistent-constructor
 */
class ToolCallMetric extends ValueObject
{
    /** @var string The metric's key: the reporting package's prefix, a dot and a name (`<package>.<name>`) */
    public string $metricKey = '';

    /** @var int The value, never negative: a count, milliseconds, or 0 / 1 for a flag; over a turn the sum */
    public int $value = 0;

    /**
     * @var int|null The calls the value comes from; null = one call (a call's own row stores none, a row written
     *      before stored 1, which reads the same), else the reporting calls over a turn ({@see getCallCount()})
     */
    public ?int $callCount = null;

    /**
     * A metric; null for a key that is no `<package>.<name>` key ({@see normalizeMetricKey()}) and for a negative value
     * or call count
     */
    public static function of(string $metricKey, int $value, int $callCount = 1): ?static
    {
        $normalizedMetricKey = static::normalizeMetricKey($metricKey);
        if ($normalizedMetricKey === null || $value < 0 || $callCount < 0) {
            return null;
        }
        $toolCallMetric = new static();
        $toolCallMetric->metricKey = $normalizedMetricKey;
        $toolCallMetric->value = $value;
        $toolCallMetric->callCount = $callCount === 1 ? null : $callCount;
        return $toolCallMetric;
    }

    /**
     * A metric key as stored: trimmed, a valid key ({@see ToolCallOutcomeText::normalizeKey()}) with at least one dot
     * between the package's prefix and the name, so the keys of two packages never collide; null otherwise
     */
    public static function normalizeMetricKey(string $metricKey): ?string
    {
        $normalizedMetricKey = ToolCallOutcomeText::normalizeKey($metricKey);
        return $normalizedMetricKey !== null && str_contains($normalizedMetricKey, '.') ? $normalizedMetricKey : null;
    }

    /** The calls the value comes from: 1 on a call's own row */
    public function getCallCount(): int
    {
        return $this->callCount ?? 1;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->metricKey);
    }
}
