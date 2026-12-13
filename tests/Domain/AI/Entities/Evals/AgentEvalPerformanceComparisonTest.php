<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRows;
use DDD\Domain\AI\Entities\Evals\AgentEvalPerformanceComparison;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The directional comparison of two cases of one run (`expect.performance.lowerThanCase`): each named figure must be
 * lower than the other case's, repetitions by their average, a figure measured on one side only is not compared.
 */
class AgentEvalPerformanceComparisonTest extends UnitTestCase
{
    public function testTheBlockNeedsACaseAndAFigure(): void
    {
        self::assertNull(AgentEvalPerformanceComparison::fromBudgetBlock([]));
        self::assertNull(AgentEvalPerformanceComparison::fromBudgetBlock(['lowerThanCase' => ['case' => 'b']]));
        $agentEvalPerformanceComparison = AgentEvalPerformanceComparison::fromBudgetBlock(['lowerThanCase' => ['case' => ' b ', 'figures' => ['modelCostUsd', 3]]]);
        self::assertSame('b', $agentEvalPerformanceComparison?->otherCaseId);
        self::assertSame(['modelCostUsd'], $agentEvalPerformanceComparison?->figureKeys);
    }

    public function testEachFigureMustBeLowerThanTheOtherCasesAverage(): void
    {
        $agentEvalCaseRows = AgentEvalCaseRows::fromRows(
            $this->buildRow('cost', ['modelCostUsd' => 0.4, 'topTierCostShare' => 0.3, 'conversationWallSeconds' => 300.0]),
            $this->buildRow('cost', ['modelCostUsd' => 0.6, 'topTierCostShare' => 0.5, 'conversationWallSeconds' => 280.0]),
            $this->buildRow('speed', ['modelCostUsd' => 0.9, 'topTierCostShare' => 0.4, 'conversationWallSeconds' => 200.0]),
        );
        $agentEvalPerformanceComparison = AgentEvalPerformanceComparison::fromBudgetBlock(['lowerThanCase' => ['case' => 'speed', 'figures' => ['modelCostUsd', 'topTierCostShare']]]);

        self::assertSame(
            ['performance: topTierCostShare is 0.4, not lower than 0.4 of speed'],
            $agentEvalPerformanceComparison?->evaluateRows('cost', $agentEvalCaseRows)
        );
        $speedComparison = AgentEvalPerformanceComparison::fromBudgetBlock(['lowerThanCase' => ['case' => 'cost', 'figures' => ['conversationWallSeconds']]]);
        self::assertSame([], $speedComparison?->evaluateRows('speed', $agentEvalCaseRows));
    }

    public function testAFigureMeasuredOnOneSideOnlyIsNotCompared(): void
    {
        $agentEvalCaseRows = AgentEvalCaseRows::fromRows(
            $this->buildRow('cost', ['topTierCostShare' => null]),
            $this->buildRow('speed', ['topTierCostShare' => 0.2]),
        );
        $agentEvalPerformanceComparison = AgentEvalPerformanceComparison::fromBudgetBlock(['lowerThanCase' => ['case' => 'speed', 'figures' => ['topTierCostShare']]]);

        self::assertSame([], $agentEvalPerformanceComparison?->evaluateRows('cost', $agentEvalCaseRows));
        self::assertSame([], $agentEvalPerformanceComparison?->evaluateRows('missing', $agentEvalCaseRows));
    }

    /** @param array<string, float|null> $performance */
    protected function buildRow(string $caseId, array $performance): AgentEvalCaseRow
    {
        return AgentEvalCaseRow::fromArray(['suite' => 'tools', 'case' => $caseId, 'passed' => true, 'performance' => $performance]);
    }
}
