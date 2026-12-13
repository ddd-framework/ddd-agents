<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Metrics;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The measured facts of one tool call ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$metrics}), or
 * their sums over a turn ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnMessages::sumToolCallMetrics()}),
 * keyed by metric key, at most {@see MAX_METRICS}.
 *
 * @property ToolCallMetric[] $elements
 * @method ToolCallMetric[] getElements()
 * @method ToolCallMetric|null getByUniqueKey(string $uniqueKey)
 */
class ToolCallMetrics extends ObjectSet
{
    /** @var int The metrics one call keeps; a further key is dropped (a key already set is replaced) */
    public const int MAX_METRICS = 16;

    /** The metric of a key, trimmed like a report ({@see ToolCallMetric::normalizeMetricKey()}); null when none */
    public function findMetric(string $metricKey): ?ToolCallMetric
    {
        $normalizedMetricKey = ToolCallMetric::normalizeMetricKey($metricKey);
        return $normalizedMetricKey !== null ? $this->getByUniqueKey(ToolCallMetric::uniqueKeyStatic($normalizedMetricKey)) : null;
    }

    /** The value of a metric; null when it was not reported */
    public function findValueOfMetric(string $metricKey): ?int
    {
        return $this->findMetric($metricKey)?->value;
    }

    /** Sets a metric of a call: a key already set is replaced, a new key past {@see MAX_METRICS} is dropped */
    public function setMetric(ToolCallMetric $toolCallMetric): void
    {
        $existingMetric = $this->findMetric($toolCallMetric->metricKey);
        if ($existingMetric !== null) {
            $existingMetric->value = $toolCallMetric->value;
            $existingMetric->callCount = $toolCallMetric->callCount;
            return;
        }
        if ($this->count() >= static::MAX_METRICS) {
            return;
        }
        $this->add($toolCallMetric);
    }

    /** Adds a metric to the sums: its value and its calls add to those of the same key */
    public function addSummed(ToolCallMetric $toolCallMetric): void
    {
        $existingMetric = $this->findMetric($toolCallMetric->metricKey);
        if ($existingMetric === null) {
            $summedMetric = ToolCallMetric::of($toolCallMetric->metricKey, $toolCallMetric->value, $toolCallMetric->getCallCount());
            if ($summedMetric !== null) {
                $this->add($summedMetric);
            }
            return;
        }
        $existingMetric->value += $toolCallMetric->value;
        $existingMetric->callCount = $existingMetric->getCallCount() + $toolCallMetric->getCallCount();
    }

    /**
     * The sums as the `turnEnd` event carries them: per metric key its total and the calls that reported it, sorted by
     * key; null when no call reported a metric
     *
     * @return array<string, array<string, int>>|null
     */
    public function toEventPayload(): ?array
    {
        if ($this->count() === 0) {
            return null;
        }
        $payload = [];
        foreach ($this->getElements() as $toolCallMetric) {
            $payload[$toolCallMetric->metricKey] = ['value' => $toolCallMetric->value, 'calls' => $toolCallMetric->getCallCount()];
        }
        ksort($payload);
        return $payload;
    }

    /** One line of the metrics, sorted by key (`demo.loadMs 840 (3 calls), demo.cacheMiss 1 (3 calls)`); '' when empty */
    public function buildSummaryLine(): string
    {
        $metricTexts = [];
        foreach ($this->getElements() as $toolCallMetric) {
            $metricTexts[$toolCallMetric->metricKey] = $toolCallMetric->getCallCount() === 1
                ? sprintf('%s %d', $toolCallMetric->metricKey, $toolCallMetric->value)
                : sprintf('%s %d (%d calls)', $toolCallMetric->metricKey, $toolCallMetric->value, $toolCallMetric->getCallCount());
        }
        ksort($metricTexts);
        return implode(', ', $metricTexts);
    }
}
