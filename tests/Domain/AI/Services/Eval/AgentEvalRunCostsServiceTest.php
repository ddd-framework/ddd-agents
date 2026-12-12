<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Services\AIUsageEnvelopesService;
use DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService;
use DDD\Domain\AI\Services\UsageLogs\AIUsageLogsService;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * Measuring a case: with the usage log on, every booking of the case outside a nested recording lands in its part
 * (judge, simulated owner, decision model, other) and the agent's part is the row's `costUsd`; with it off the row's own
 * figures count and the case is marked as measured without the usage log. The cost limit: the package default, the
 * application's value (null or 0 = none), `--max-cost` over both. The estimate: the newest stored runs' mean judge cost
 * per judged case, else the fallback constant.
 */
class AgentEvalRunCostsServiceTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testACaseIsMeasuredFromItsBookingsWhenTheUsageLogIsOn(): void
    {
        Config::overrideSettingForTest(AIUsageLogsService::CONFIG_ENABLED, true);
        $agentEvalRunCostsService = $this->getRunCostsService();
        $aIUsageEnvelopesService = $this->getUsageEnvelopesService();

        $caseBookedCosts = $agentEvalRunCostsService->startMeasuringCaseCosts();
        $aIUsageEnvelopesService->recordBookedCost(AgentAIUsageScope::AI_AGENT_SIMULATE_OWNER, 0.02);
        $aIUsageEnvelopesService->recordBookedCost(AgentAIUsageScope::AI_AGENT_JUDGE_EVALUATION, 0.12);
        $aIUsageEnvelopesService->recordBookedCost(AgentAIUsageScope::AI_AGENT_DECIDE_TURN, 0.004);
        $aIUsageEnvelopesService->recordBookedCost('AI.CONVERSATION.SUMMARIZE', 0.001);
        // the agent's own calls are counted on its message rows, never twice
        $aIUsageEnvelopesService->recordBookedCost(AgentAIUsageScope::AI_CONVERSATION_SEND_MESSAGE, 0.5);
        // a nested recording (a reply's overhead) is stored on the conversation and read from there, not here
        $replyOverheadCosts = $aIUsageEnvelopesService->startRecordingBookedCosts();
        $aIUsageEnvelopesService->recordBookedCost(AgentAIUsageScope::AI_AGENT_DECIDE_TURN, 0.3);
        $aIUsageEnvelopesService->stopRecordingBookedCosts($replyOverheadCosts);
        $agentEvalCaseRow = AgentEvalCaseRow::fromArray(['case' => 'c', 'passed' => true, 'costUsd' => 0.01, 'judgeCostUsd' => 0.12, 'driverCostUsd' => 0.02]);
        $agentEvalRunCosts = $agentEvalRunCostsService->finishMeasuringCaseCosts($caseBookedCosts, $agentEvalCaseRow);
        $agentEvalRunCostsService->stampRunCostsOnRow($agentEvalCaseRow, $agentEvalRunCosts);

        self::assertEqualsWithDelta(
            [0.01, 0.004, 0.02, 0.12, 0.001],
            [$agentEvalRunCosts->agentCostUsd, $agentEvalRunCosts->decisionModelCostUsd, $agentEvalRunCosts->simulatedOwnerCostUsd, $agentEvalRunCosts->judgeCostUsd, $agentEvalRunCosts->otherCostUsd],
            1e-9
        );
        self::assertSame([1, 1, 0], [$agentEvalRunCosts->measuredCases, $agentEvalRunCosts->judgedCases, $agentEvalRunCosts->casesWithoutUsageLog]);
        self::assertEqualsWithDelta(0.155, $agentEvalCaseRow->getValue(AgentEvalRunCosts::ROW_KEY)['totalCostUsd'], 1e-9);
        $aIUsageEnvelopesService->recordBookedCost(AgentAIUsageScope::AI_AGENT_JUDGE_EVALUATION, 1.0);
        self::assertEqualsWithDelta(0.145, $caseBookedCosts->totalCostInUSD, 1e-9, 'the recording is closed: a later booking is not the case\'s');
    }

    public function testWithoutTheUsageLogTheRowsOwnFiguresCountAsALowerBound(): void
    {
        Config::overrideSettingForTest(AIUsageLogsService::CONFIG_ENABLED, false);
        $agentEvalRunCostsService = $this->getRunCostsService();

        $caseBookedCosts = $agentEvalRunCostsService->startMeasuringCaseCosts();
        $agentEvalRunCosts = $agentEvalRunCostsService->finishMeasuringCaseCosts(
            $caseBookedCosts,
            AgentEvalCaseRow::fromArray(['case' => 'c', 'passed' => true, 'costUsd' => 0.01, 'judgeCostUsd' => 0.12, 'driverCostUsd' => 0.02])
        );

        self::assertEqualsWithDelta([0.01, 0.02, 0.12], [$agentEvalRunCosts->agentCostUsd, $agentEvalRunCosts->simulatedOwnerCostUsd, $agentEvalRunCosts->judgeCostUsd], 1e-9);
        self::assertSame(1, $agentEvalRunCosts->casesWithoutUsageLog);
        self::assertFalse($agentEvalRunCosts->isComplete());
    }

    public function testTheCostLimitIsTheOptionElseTheApplicationsValueElseThePackageDefault(): void
    {
        $agentEvalRunCostsService = $this->getRunCostsService();

        self::assertSame(AgentEvalRunCostsService::DEFAULT_MAX_COST_IN_USD, $agentEvalRunCostsService->resolveMaxCostInUSD(null), 'not unlimited by default');
        self::assertSame(20.0, $agentEvalRunCostsService->resolveMaxCostInUSD(null));
        self::assertSame(5.5, $agentEvalRunCostsService->resolveMaxCostInUSD('5.5'));
        self::assertNull($agentEvalRunCostsService->resolveMaxCostInUSD('0'), '--max-cost=0: no limit');
        Config::overrideSettingForTest(AgentEvalRunCostsService::MAX_COST_SETTING, 50);
        self::assertSame(50.0, $agentEvalRunCostsService->resolveMaxCostInUSD(null));
        self::assertSame(1.0, $agentEvalRunCostsService->resolveMaxCostInUSD('1'), 'the option wins');
        Config::overrideSettingForTest(AgentEvalRunCostsService::MAX_COST_SETTING, 0);
        self::assertNull($agentEvalRunCostsService->resolveMaxCostInUSD(null), 'an explicit 0: no limit');
    }

    public function testTheBudgetIsReachedAtTheLimitAndNeverWithoutOne(): void
    {
        $agentEvalRunCostsService = $this->getRunCostsService();
        $agentEvalRunCosts = AgentEvalRunCosts::fromArray(['agentCostUsd' => 0.5, 'judgeCostUsd' => 0.5]);

        self::assertTrue($agentEvalRunCostsService->isBudgetReached($agentEvalRunCosts, 1.0), 'every part counts');
        self::assertFalse($agentEvalRunCostsService->isBudgetReached($agentEvalRunCosts, 1.5));
        self::assertFalse($agentEvalRunCostsService->isBudgetReached($agentEvalRunCosts, null));
        self::assertSame(
            'budget of 1 USD reached after 7 of 30 cases (measured $1.0000); remaining cases not run',
            $agentEvalRunCostsService->buildBudgetReachedLine(1.0, $agentEvalRunCosts, 7, 30)
        );
    }

    public function testTheEstimateUsesTheStoredRunsMeanElseTheFallback(): void
    {
        $agentEvalRunCostsService = new AgentEvalRunCostsServiceWithStoredRunsDouble();

        $fallbackEstimate = $agentEvalRunCostsService->estimateJudgedRunCost(100, 20.0);
        self::assertFalse($fallbackEstimate->isFromHistory());
        self::assertEqualsWithDelta(100 * AgentEvalRunCostsService::FALLBACK_JUDGE_COST_PER_CASE_IN_USD, $fallbackEstimate->getEstimatedJudgeCostUsd(), 1e-9);
        self::assertStringContainsString('fallback: no stored run measured the judge', $fallbackEstimate->buildEstimateLine());
        self::assertStringContainsString('the run stops at 20.00 USD', $fallbackEstimate->buildEstimateLine());

        $agentEvalRunCostsService->storedRunCosts = AgentEvalRunCosts::fromArray(['judgeCostUsd' => 3.0, 'judgedCases' => 40, 'measuredCases' => 40]);
        $historyEstimate = $agentEvalRunCostsService->estimateJudgedRunCost(10, null);
        self::assertTrue($historyEstimate->isFromHistory());
        self::assertEqualsWithDelta(0.75, $historyEstimate->getEstimatedJudgeCostUsd(), 1e-9);
        self::assertSame(
            'Estimated judge cost: ~$0.75 = 10 judged case(s) × $0.0750/case (mean of 40 judged case(s) of the newest stored runs) — agent, simulated owner and decision model come on top; no cost limit',
            $historyEstimate->buildEstimateLine()
        );
    }

    protected function getRunCostsService(): AgentEvalRunCostsService
    {
        /** @var AgentEvalRunCostsService $agentEvalRunCostsService */
        $agentEvalRunCostsService = DDDService::instance()->getService(AgentEvalRunCostsService::class);
        return $agentEvalRunCostsService;
    }

    protected function getUsageEnvelopesService(): AIUsageEnvelopesService
    {
        /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
        $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
        return $aIUsageEnvelopesService;
    }
}
