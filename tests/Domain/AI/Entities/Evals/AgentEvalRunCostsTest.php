<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRows;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunSummary;
use DDD\Domain\AI\Entities\Evals\AgentEvalStoredRunOptions;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCase;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The whole cost of an evaluation run: split by who made the calls, summed over the rows (a row without the block
 * counts its own figures and marks the total as a lower bound, a first attempt is paid too, a case that never ran
 * counts nothing), carried by the run summary and the stored run, and printed with the TOTAL first.
 */
class AgentEvalRunCostsTest extends UnitTestCase
{
    public function testEveryBookedScopeGoesToItsPartAndTheTotalIsTheirSum(): void
    {
        $agentEvalRunCosts = AgentEvalRunCosts::newInstance();
        $agentEvalRunCosts->addCostOfUsageScope(AgentAIUsageScope::AI_AGENT_DECIDE_TURN, 0.01);
        $agentEvalRunCosts->addCostOfUsageScope(AgentAIUsageScope::AI_AGENT_SIMULATE_OWNER, 0.02);
        $agentEvalRunCosts->addCostOfUsageScope(AgentAIUsageScope::AI_AGENT_JUDGE_EVALUATION, 0.12);
        $agentEvalRunCosts->addCostOfUsageScope(AgentAIUsageScope::AI_CONVERSATION_SEND_MESSAGE, 0.004);
        $agentEvalRunCosts->addCostOfUsageScope('AI.CONVERSATION.SUMMARIZE', 0.003);

        self::assertEqualsWithDelta(
            [0.004, 0.01, 0.02, 0.12, 0.003],
            [$agentEvalRunCosts->agentCostUsd, $agentEvalRunCosts->decisionModelCostUsd, $agentEvalRunCosts->simulatedOwnerCostUsd, $agentEvalRunCosts->judgeCostUsd, $agentEvalRunCosts->otherCostUsd],
            1e-9
        );
        self::assertEqualsWithDelta(0.157, $agentEvalRunCosts->getTotalCostUsd(), 1e-9);
    }

    public function testTheRowsAreSummedAndARowWithoutTheBlockCountsItsOwnFiguresAsALowerBound(): void
    {
        $agentEvalCaseRows = AgentEvalCaseRows::fromRowArrays([
            ['case' => 'measured', 'passed' => true, 'costUsd' => 0.01, AgentEvalRunCosts::ROW_KEY => [
                'agentCostUsd' => 0.01, 'decisionModelCostUsd' => 0.002, 'simulatedOwnerCostUsd' => 0.02, 'judgeCostUsd' => 0.12, 'otherCostUsd' => 0.001,
                'measuredCases' => 1, 'judgedCases' => 1, 'casesWithoutUsageLog' => 0,
            ]],
            ['case' => 'older', 'passed' => false, 'costUsd' => 0.03, 'judgeCostUsd' => 0.1, 'driverCostUsd' => 0.01],
            ['case' => 'locked', 'passed' => null, 'outcome' => AgentEvalCaseRow::OUTCOME_NOT_APPLICABLE, 'notApplicableReason' => 'scopeNotEligible', 'notApplicableDetail' => 'locked'],
        ]);

        $agentEvalRunCosts = AgentEvalRunCosts::fromCaseRows($agentEvalCaseRows);

        self::assertEqualsWithDelta(0.04, $agentEvalRunCosts->agentCostUsd, 1e-9);
        self::assertEqualsWithDelta(0.22, $agentEvalRunCosts->judgeCostUsd, 1e-9);
        self::assertEqualsWithDelta(0.03, $agentEvalRunCosts->simulatedOwnerCostUsd, 1e-9);
        self::assertEqualsWithDelta(0.293, $agentEvalRunCosts->getTotalCostUsd(), 1e-9);
        self::assertSame([2, 2, 1], [$agentEvalRunCosts->measuredCases, $agentEvalRunCosts->judgedCases, $agentEvalRunCosts->casesWithoutUsageLog], 'the case that never ran is not measured');
        self::assertFalse($agentEvalRunCosts->isComplete());
        self::assertStringStartsWith('TOTAL cost of the run: $0.2930 = agent $0.0400 + decision model $0.0020 + simulated owner $0.0300 + judge $0.2200 + other $0.0010', $agentEvalRunCosts->buildTotalCostLine());
        self::assertStringContainsString('(at least: 1 case(s) measured without the AI usage log', $agentEvalRunCosts->buildTotalCostLine());
    }

    public function testTheFirstAttemptOfARetriedCaseIsPaidToo(): void
    {
        $firstAttemptRow = AgentEvalCaseRow::fromArray(['case' => 'retried', 'passed' => false, 'error' => 'Deadlock found', AgentEvalRunCosts::ROW_KEY => ['judgeCostUsd' => 0.05, 'measuredCases' => 1]]);
        $secondAttemptRow = AgentEvalCaseRow::fromArray(['case' => 'retried', 'passed' => true, AgentEvalRunCosts::ROW_KEY => ['judgeCostUsd' => 0.12, 'measuredCases' => 1, 'judgedCases' => 1]]);
        $secondAttemptRow->markAsRetriedAfter('Deadlock found', $firstAttemptRow);

        $agentEvalRunCosts = AgentEvalRunCosts::fromCaseRow($secondAttemptRow);

        self::assertEqualsWithDelta(0.17, $agentEvalRunCosts->judgeCostUsd, 1e-9);
        self::assertSame([1, 1], [$agentEvalRunCosts->measuredCases, $agentEvalRunCosts->judgedCases], 'one case, measured once');
    }

    public function testTheRunSummaryCarriesTheWholeCostAndCountsTheCasesNotRun(): void
    {
        $agentEvalCaseRows = AgentEvalCaseRows::fromRowArrays([
            ['case' => 'ran', 'passed' => true, 'costUsd' => 0.01, AgentEvalRunCosts::ROW_KEY => ['agentCostUsd' => 0.01, 'judgeCostUsd' => 0.12, 'measuredCases' => 1, 'judgedCases' => 1]],
        ]);
        $notRunRow = AgentEvalCaseRow::buildNotApplicable(['case' => 'left'], AgentEvalNotApplicableReason::buildBudgetReachedReason('budget of 0.10 USD reached'));
        $agentEvalCaseRows->add($notRunRow);

        $agentEvalRunSummary = AgentEvalRunSummary::buildForSuite($agentEvalCaseRows, 'VENDOR.MODEL', 'judge');
        $metrics = $agentEvalRunSummary->buildMetricsArray();

        self::assertEqualsWithDelta(0.13, $metrics[AgentEvalRunCosts::ROW_KEY]['totalCostUsd'], 1e-9);
        self::assertSame(1, $metrics['notRunForBudget']);
        self::assertSame([1, 1, 1], [$agentEvalRunSummary->total, $agentEvalRunSummary->passed, $agentEvalRunSummary->notApplicable], 'a case not run is neither a pass nor a fail');
        self::assertTrue($notRunRow->isSkipped());
        self::assertSame('not run: budget of 0.10 USD reached', $notRunRow->getNotApplicableDetail());
    }

    public function testAJudgeUnavailableCaseIsPaidAndRedAndACaseNotRunIsNeither(): void
    {
        $judgeUnavailableRow = AgentEvalCaseRow::buildNotApplicable(
            ['case' => 'judged.na', AgentEvalRunCosts::ROW_KEY => ['agentCostUsd' => 0.01, 'judgeCostUsd' => 0.24, 'measuredCases' => 1, 'judgedCases' => 1]],
            AgentEvalNotApplicableReason::buildJudgeUnavailableReason('the judge answered without text on both attempts')
        );
        $notRunRow = AgentEvalCaseRow::buildNotApplicable(['case' => 'judged.left'], AgentEvalNotApplicableReason::buildBudgetReachedReason('budget reached'));
        $passedRow = AgentEvalCaseRow::fromArray(['case' => 'judged.ok', 'passed' => true, AgentEvalRunCosts::ROW_KEY => ['agentCostUsd' => 0.01, 'judgeCostUsd' => 0.12, 'measuredCases' => 1, 'judgedCases' => 1]]);
        $agentEvalCaseRows = AgentEvalCaseRows::newInstance();
        $agentEvalCaseRows->add($passedRow);
        $agentEvalCaseRows->add($judgeUnavailableRow);
        $agentEvalCaseRows->add($notRunRow);

        $agentEvalRunSummary = AgentEvalRunSummary::buildForSuite($agentEvalCaseRows, 'VENDOR.MODEL', 'judge');

        self::assertEqualsWithDelta(0.36, $agentEvalRunSummary->runCosts->judgeCostUsd, 1e-9, 'both calls of the J/NA case are paid');
        self::assertSame(2, $agentEvalRunSummary->runCosts->judgedCases, 'the estimate divides by the judged cases, J/NA included');
        self::assertSame([1, 1], [$agentEvalRunSummary->judgeUnavailable, $agentEvalRunSummary->notRunForBudget], 'kept apart');
        self::assertFalse($agentEvalRunSummary->hasEveryCasePassed(), 'a J/NA case makes the run red');
        self::assertFalse($judgeUnavailableRow->isNotRunForBudget());
        self::assertFalse($notRunRow->isJudgeUnavailable());

        $withoutJudgeUnavailable = AgentEvalCaseRows::newInstance();
        $withoutJudgeUnavailable->add($passedRow);
        $withoutJudgeUnavailable->add($notRunRow);
        self::assertTrue(AgentEvalRunSummary::buildForSuite($withoutJudgeUnavailable, 'VENDOR.MODEL', 'judge')->hasEveryCasePassed(), 'a case not run never makes a run red');
    }

    public function testTheStoredRunCarriesItsTotalCostAndCountsTheCasesNotRun(): void
    {
        $agentEvalCaseRows = AgentEvalCaseRows::fromRowArrays([
            ['case' => 'ran', 'passed' => true, AgentEvalRunCosts::ROW_KEY => ['agentCostUsd' => 0.02, 'judgeCostUsd' => 0.12, 'measuredCases' => 1, 'judgedCases' => 1]],
        ]);
        $notRunRow = AgentEvalCaseRow::buildNotApplicable(['case' => 'left'], AgentEvalNotApplicableReason::buildBudgetReachedReason('budget reached'));
        $agentEvalCaseRows->add($notRunRow);

        $agentEvalSuiteRun = AgentEvalSuiteRun::forFinishedRun(
            'app:agent:eval-suite',
            null,
            null,
            DateTime::fromTimestamp(1_760_000_000),
            DateTime::fromTimestamp(1_760_000_100),
            AgentEvalStoredRunOptions::newInstance(),
            null,
            $agentEvalCaseRows
        );

        self::assertSame([2, 1, 1, 0], [$agentEvalSuiteRun->casesTotal, $agentEvalSuiteRun->casesPassed, $agentEvalSuiteRun->casesNotRun, $agentEvalSuiteRun->casesFailed]);
        self::assertSame(1, $agentEvalSuiteRun->getCountedCases());
        self::assertSame(0.14, $agentEvalSuiteRun->totalCostInUSD);
        self::assertEqualsWithDelta(0.12, $agentEvalSuiteRun->runCosts?->judgeCostUsd, 1e-9);
        $agentEvalSuiteCases = array_values($agentEvalSuiteRun->agentEvalSuiteCases->getElements());
        self::assertSame(AgentEvalSuiteCase::VERDICT_NOT_RUN, $agentEvalSuiteCases[1]->verdict);
        self::assertStringContainsString('1/1 passed, 1 not run (cost limit), total cost $0.14', $agentEvalSuiteRun->getSummaryLine());
    }
}
