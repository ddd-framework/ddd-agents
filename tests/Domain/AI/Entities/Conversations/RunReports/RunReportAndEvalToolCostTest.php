<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\RunReports;

use DDD\Domain\AI\Entities\Conversations\RunReports\AIConversationRunReport;
use DDD\Domain\AI\Entities\Conversations\RunReports\AIConversationRunReportMessageRows;
use DDD\Domain\AI\Entities\Evals\AgentEvalPerformanceBudget;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunFigures;
use DDD\Symfony\Commands\Agents\AgentRunReportCommand;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Pictures and priced tools often cost more than the model in a picture job: the run report shows the tool cost beside
 * the model cost with their total, and `expect.performance` bounds the model cost, the tool cost and the total apart.
 */
class RunReportAndEvalToolCostTest extends UnitTestCase
{
    public function testTheRunReportSumsTheToolCostBesideTheModelCost(): void
    {
        $rows = [
            ['i' => 1, 'role' => 'USER', 't' => 'TEXT', 'c' => '2026-12-13 10:00:00', 'u' => '2026-12-13 10:00:00', 'snap' => 0, 'cost' => 0.0],
            ['i' => 2, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'c' => '2026-12-13 10:00:05', 'u' => '2026-12-13 10:00:05', 'snap' => 1, 'egress' => 2000, 'cost' => 0.1, 'tool' => 'generateImages', 'toolCost' => 0.042],
            ['i' => 3, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'c' => '2026-12-13 10:00:09', 'u' => '2026-12-13 10:00:09', 'snap' => 0, 'cost' => 0.0, 'tool' => 'generateImages', 'toolCost' => 0.084],
            ['i' => 4, 'role' => 'ASSISTANT', 't' => 'TEXT', 'c' => '2026-12-13 10:00:20', 'u' => '2026-12-13 10:00:20', 'snap' => 1, 'egress' => 1000, 'cost' => 0.02],
        ];

        $runReport = AIConversationRunReport::buildFromRows(AIConversationRunReportMessageRows::fromRowArrays($rows));

        self::assertNotNull($runReport);
        self::assertEqualsWithDelta(0.12, $runReport->modelCostInUSD, 0.000001);
        self::assertEqualsWithDelta(0.126, $runReport->toolCostInUSD, 0.000001);
        self::assertEqualsWithDelta(0.246, $runReport->totalCostInUSD, 0.000001);
        self::assertContains('tool $', AgentRunReportCommand::RUN_TABLE_HEADERS);
        self::assertContains('total $', AgentRunReportCommand::RUN_TABLE_HEADERS);
    }

    public function testThePerformanceBudgetBoundsModelToolAndTotalCostApart(): void
    {
        $figures = AgentEvalRunFigures::newInstance();
        $figures->costUsd = 1.2;
        $figures->modelCostUsd = 0.4;
        $figures->toolCostUsd = 0.8;

        self::assertSame([], AgentEvalPerformanceBudget::fromBudgetBlock(['maxModelCostUsd' => 0.5])->evaluateFigures($figures), 'the model alone stays inside');
        self::assertSame(
            ['performance: toolCostUsd is 0.8, the budget allows 0.5'],
            AgentEvalPerformanceBudget::fromBudgetBlock(['maxToolCostUsd' => 0.5])->evaluateFigures($figures)
        );
        self::assertSame(
            ['performance: totalCostUsd is 1.2, the budget allows 1'],
            AgentEvalPerformanceBudget::fromBudgetBlock(['maxTotalCostUsd' => 1.0])->evaluateFigures($figures)
        );
        self::assertSame(1.2, $figures->toArray()['totalCostUsd']);
    }
}
