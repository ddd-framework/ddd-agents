<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A comparison of two cases of one run (`expect.performance.lowerThanCase` of a case): each named figure of the case
 * ({@see AgentEvalRunFigures::toArray()}, e.g. `modelCostUsd`, `topTierCostShare`, `conversationWallSeconds`) must be
 * LOWER than the same figure of the other case — the directional check of two runs of one job under different settings
 * (the same picture job under the optimisation goal COST and under SPEED). Repetitions count by their mean. Checked
 * after every case of the run ended ({@see applyComparisonsOfFixturesToRows()}): by `app:agent:eval-tools` at the end of
 * its run, by `app:agent:eval-suite` once all rows of a run (one model in one flavor) are in, since each of its cases
 * runs in a child process of its own; when either case has no measured value of a figure, that figure is not compared.
 *
 *     "performance": { "lowerThanCase": { "case": "<id of the other case>", "figures": ["modelCostUsd", "topTierCostShare"] } }
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalPerformanceComparison extends ValueObject
{
    /** The key of the comparison in `expect.performance`. */
    public const string BLOCK_KEY = 'lowerThanCase';

    /** The id of the case whose figures this case's must stay below. */
    public string $otherCaseId = '';

    /** @var string[] the figures compared (keys of {@see AgentEvalRunFigures::toArray()}) */
    public array $figureKeys = [];

    /**
     * The comparison of a case's `expect.performance` block; null without `lowerThanCase`, without a case id or
     * without a figure.
     *
     * @param array<string, mixed> $performanceBudgetBlock
     */
    public static function fromBudgetBlock(array $performanceBudgetBlock): ?static
    {
        $comparisonBlock = $performanceBudgetBlock[self::BLOCK_KEY] ?? null;
        if (!is_array($comparisonBlock) || !is_string($comparisonBlock['case'] ?? null) || trim($comparisonBlock['case']) === '') {
            return null;
        }
        $agentEvalPerformanceComparison = new static();
        $agentEvalPerformanceComparison->otherCaseId = trim($comparisonBlock['case']);
        foreach (is_array($comparisonBlock['figures'] ?? null) ? $comparisonBlock['figures'] : [] as $figureKey) {
            if (is_string($figureKey) && trim($figureKey) !== '') {
                $agentEvalPerformanceComparison->figureKeys[] = trim($figureKey);
            }
        }
        return $agentEvalPerformanceComparison->figureKeys === [] ? null : $agentEvalPerformanceComparison;
    }

    /**
     * The failures of the comparison of the rows of the case `$caseId` against the rows of the other case, both taken
     * from `$agentEvalCaseRows`: one text per figure whose average is not lower.
     *
     * @return string[]
     */
    public function evaluateRows(string $caseId, AgentEvalCaseRows $agentEvalCaseRows): array
    {
        $failures = [];
        foreach ($this->figureKeys as $figureKey) {
            $ownAverage = static::averageFigureOfCase($agentEvalCaseRows, $caseId, $figureKey);
            $otherAverage = static::averageFigureOfCase($agentEvalCaseRows, $this->otherCaseId, $figureKey);
            if ($ownAverage === null || $otherAverage === null || $ownAverage < $otherAverage) {
                continue;
            }
            $failures[] = sprintf(
                'performance: %s is %s, not lower than %s of %s',
                $figureKey,
                static::formatNumber($ownAverage),
                static::formatNumber($otherAverage),
                $this->otherCaseId
            );
        }
        return $failures;
    }

    /**
     * Applies the comparisons of every case of `$agentEvalFixtures` to the rows of one run: a row of a case whose
     * comparison failed gets the failures and no longer passes. Returns one line per compared figure (passed, failed or
     * not measured), for the run's report.
     *
     * @return string[]
     */
    public static function applyComparisonsOfFixturesToRows(AgentEvalFixtures $agentEvalFixtures, AgentEvalCaseRows $agentEvalCaseRows): array
    {
        $comparisonLines = [];
        foreach ($agentEvalFixtures->getElements() as $agentEvalFixture) {
            if (!$agentEvalFixture->hasCases()) {
                continue;
            }
            foreach ($agentEvalFixture->getCases()->getElements() as $agentEvalCase) {
                $performanceBudgetBlock = $agentEvalCase->getExpect()['performance'] ?? null;
                $agentEvalPerformanceComparison = is_array($performanceBudgetBlock) ? static::fromBudgetBlock($performanceBudgetBlock) : null;
                if ($agentEvalPerformanceComparison === null || !static::hasRowsOfCase($agentEvalCaseRows, $agentEvalCase->getId())) {
                    continue;
                }
                array_push($comparisonLines, ...$agentEvalPerformanceComparison->describeRows($agentEvalCase->getId(), $agentEvalCaseRows));
                $comparisonFailures = $agentEvalPerformanceComparison->evaluateRows($agentEvalCase->getId(), $agentEvalCaseRows);
                if ($comparisonFailures === []) {
                    continue;
                }
                foreach ($agentEvalCaseRows->getElements() as $agentEvalCaseRow) {
                    if ($agentEvalCaseRow->getCaseId() !== $agentEvalCase->getId() || !$agentEvalCaseRow->hasPerformance()) {
                        continue;
                    }
                    $rowFailures = $agentEvalCaseRow->getValue('failures');
                    $agentEvalCaseRow->setValue('failures', [...(is_array($rowFailures) ? $rowFailures : []), ...$comparisonFailures]);
                    $agentEvalCaseRow->setValue('passed', false);
                }
            }
        }
        return $comparisonLines;
    }

    /**
     * One line per figure of the comparison of the case `$caseId` against the other case, for a report:
     * `<case> < <other case>: <figure> <mean> < <mean> (runs n/m) ok`, `… NOT LOWER`, or `… not measured`.
     *
     * @return string[]
     */
    public function describeRows(string $caseId, AgentEvalCaseRows $agentEvalCaseRows): array
    {
        $comparisonLines = [];
        foreach ($this->figureKeys as $figureKey) {
            $ownAverage = static::averageFigureOfCase($agentEvalCaseRows, $caseId, $figureKey);
            $otherAverage = static::averageFigureOfCase($agentEvalCaseRows, $this->otherCaseId, $figureKey);
            if ($ownAverage === null || $otherAverage === null) {
                $comparisonLines[] = sprintf('%s < %s: %s not measured on both sides (not compared)', $caseId, $this->otherCaseId, $figureKey);
                continue;
            }
            $comparisonLines[] = sprintf(
                '%s < %s: %s %s < %s (runs %d/%d) %s',
                $caseId,
                $this->otherCaseId,
                $figureKey,
                static::formatNumber($ownAverage),
                static::formatNumber($otherAverage),
                static::countMeasuredRowsOfCase($agentEvalCaseRows, $caseId, $figureKey),
                static::countMeasuredRowsOfCase($agentEvalCaseRows, $this->otherCaseId, $figureKey),
                $ownAverage < $otherAverage ? 'ok' : 'NOT LOWER'
            );
        }
        return $comparisonLines;
    }

    /** Whether `$agentEvalCaseRows` holds a row of the case `$caseId`. */
    public static function hasRowsOfCase(AgentEvalCaseRows $agentEvalCaseRows, string $caseId): bool
    {
        foreach ($agentEvalCaseRows->getElements() as $agentEvalCaseRow) {
            if ($agentEvalCaseRow->getCaseId() === $caseId) {
                return true;
            }
        }
        return false;
    }

    /** The number of measured rows of a case that carry the figure as a number. */
    public static function countMeasuredRowsOfCase(AgentEvalCaseRows $agentEvalCaseRows, string $caseId, string $figureKey): int
    {
        $measuredRows = 0;
        foreach ($agentEvalCaseRows->getElements() as $agentEvalCaseRow) {
            $performanceBlock = $agentEvalCaseRow->getCaseId() === $caseId && $agentEvalCaseRow->hasPerformance() ? $agentEvalCaseRow->getValue('performance') : null;
            if (is_array($performanceBlock) && is_numeric($performanceBlock[$figureKey] ?? null)) {
                $measuredRows++;
            }
        }
        return $measuredRows;
    }

    /** The average of a figure over the measured rows of a case that carry it as a number; null when none does. */
    public static function averageFigureOfCase(AgentEvalCaseRows $agentEvalCaseRows, string $caseId, string $figureKey): ?float
    {
        $values = [];
        foreach ($agentEvalCaseRows->getElements() as $agentEvalCaseRow) {
            if ($agentEvalCaseRow->getCaseId() !== $caseId || !$agentEvalCaseRow->hasPerformance()) {
                continue;
            }
            $performanceBlock = $agentEvalCaseRow->getValue('performance');
            if (is_array($performanceBlock) && is_numeric($performanceBlock[$figureKey] ?? null)) {
                $values[] = (float)$performanceBlock[$figureKey];
            }
        }
        return $values === [] ? null : array_sum($values) / count($values);
    }

    protected static function formatNumber(float $number): string
    {
        return rtrim(rtrim(number_format($number, 4, '.', ''), '0'), '.');
    }
}
