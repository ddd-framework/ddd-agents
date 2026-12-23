<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval\Runs;

use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimateLine;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunRefusalTexts;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunStartRefusedException;
use DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The estimate of a selection: each case run of the agent priced by its own history (MEASURED), else its model's mean
 * in the flavor (ASSUMED), else the default unit (DEFAULT); the judge, the simulated owner and the rest from the stored
 * runs' costs by part; write cases a production stage refuses cost nothing; the cap presets lie above the estimate (or
 * the top of the range); the blockers name why a start would be refused; an unreadable history prices everything at the
 * default.
 */
class AgentEvalRunEstimateServiceTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testEachAgentCaseRunTakesItsMeasuredElseAssumedElseDefaultUnit(): void
    {
        Config::overrideSettingForTest(AgentEvalRunCostsService::UNMEASURED_CASE_COST_SETTING, 0.5);
        $agentEvalRunEstimateService = new AgentEvalRunEstimateServiceWithHistoryDouble();
        $agentEvalRunEstimateService->planTask('catalog.list', null, 'call');
        $agentEvalRunEstimateService->planTask('catalog.edit', null, 'call');
        $agentEvalRunEstimateService->planTask('catalog.list', 'VENDOR.MODEL_A', 'call');
        $agentEvalRunEstimateService->caseCostHistory = ['catalog.list||call' => 0.02];
        $agentEvalRunEstimateService->modelFlavorMeanCosts = ['||call' => 0.03, '|VENDOR.MODEL_B|call' => 0.9];

        $agentEvalRunEstimate = $agentEvalRunEstimateService->estimateSelection(AgentEvalRunSelection::fromFilters(['tools'], [], ['call']));

        $defaultModelLine = $agentEvalRunEstimate->lines->findLine(AgentEvalRunEstimateLine::PART_AGENT);
        self::assertNotNull($defaultModelLine);
        self::assertSame([2, 1, 1, 0], [$defaultModelLine->caseRuns, $defaultModelLine->measuredCaseRuns, $defaultModelLine->assumedCaseRuns, $defaultModelLine->defaultCaseRuns]);
        self::assertSame(AgentEvalRunEstimateLine::UNIT_SOURCE_MIXED, $defaultModelLine->unitSource);
        self::assertEqualsWithDelta(0.05, $defaultModelLine->costInUSD, 1e-9);
        $modelALine = $agentEvalRunEstimate->lines->findLine(AgentEvalRunEstimateLine::PART_AGENT, 'VENDOR.MODEL_A');
        self::assertNotNull($modelALine);
        self::assertSame(AgentEvalRunEstimateLine::UNIT_SOURCE_DEFAULT, $modelALine->unitSource, 'no history of the case or the model: the default unit');
        self::assertEqualsWithDelta(0.5, $modelALine->costInUSD, 1e-9);
        self::assertEqualsWithDelta(0.55, $agentEvalRunEstimate->costInUSD, 1e-9);
        self::assertSame(3, $agentEvalRunEstimate->plannedCaseRuns);
        self::assertTrue($agentEvalRunEstimate->isStartable());
        self::assertTrue($agentEvalRunEstimate->isHistoryReadable);
        self::assertGreaterThan(0, $agentEvalRunEstimate->estimatedSeconds);
    }

    public function testTheHarnessPartsComeFromTheStoredRunsAndTheJudgeFallsBackWithoutThem(): void
    {
        $agentEvalRunEstimateService = new AgentEvalRunEstimateServiceWithHistoryDouble();
        $agentEvalRunEstimateService->planTask('catalog.list', null, 'judge');
        $agentEvalRunEstimateService->planTask('catalog.edit', null, 'judge');
        $agentEvalRunEstimateService->caseCostHistory = ['catalog.list||judge' => 0.1, 'catalog.edit||judge' => 0.1];

        $withoutRuns = $agentEvalRunEstimateService->estimateSelection(AgentEvalRunSelection::fromFilters(['tools'], [], ['judge']));
        $fallbackJudgeLine = $withoutRuns->lines->findLine(AgentEvalRunEstimateLine::PART_JUDGE);
        self::assertSame(AgentEvalRunEstimateLine::UNIT_SOURCE_DEFAULT, $fallbackJudgeLine?->unitSource);
        self::assertEqualsWithDelta(2 * AgentEvalRunCostsService::FALLBACK_JUDGE_COST_PER_CASE_IN_USD, $fallbackJudgeLine->costInUSD, 1e-9);
        self::assertNull($withoutRuns->lines->findLine(AgentEvalRunEstimateLine::PART_OTHER));

        $summedRunCosts = AgentEvalRunCosts::newInstance();
        $summedRunCosts->judgeCostUsd = 0.8;
        $summedRunCosts->simulatedOwnerCostUsd = 0.4;
        $summedRunCosts->judgedCases = 4;
        $summedRunCosts->decisionModelCostUsd = 0.2;
        $summedRunCosts->otherCostUsd = 0.1;
        $summedRunCosts->measuredCases = 10;
        $agentEvalRunEstimateService->summedRunCosts = $summedRunCosts;
        $withRuns = $agentEvalRunEstimateService->estimateSelection(AgentEvalRunSelection::fromFilters(['tools'], [], ['judge']));
        self::assertEqualsWithDelta(0.4, $withRuns->lines->findLine(AgentEvalRunEstimateLine::PART_JUDGE)?->costInUSD, 1e-9);
        self::assertEqualsWithDelta(0.2, $withRuns->lines->findLine(AgentEvalRunEstimateLine::PART_SIMULATED_OWNER)?->costInUSD, 1e-9);
        self::assertEqualsWithDelta(0.04, $withRuns->lines->findLine(AgentEvalRunEstimateLine::PART_DECISION_MODEL)?->costInUSD, 1e-9);
        self::assertEqualsWithDelta(0.02, $withRuns->lines->findLine(AgentEvalRunEstimateLine::PART_OTHER)?->costInUSD, 1e-9);
        self::assertNull($withRuns->lines->findLine(AgentEvalRunEstimateLine::PART_ADVISOR), 'an advisor that never cost anything has no line');
        self::assertEqualsWithDelta(0.2 + 0.4 + 0.2 + 0.04 + 0.02, $withRuns->costInUSD, 1e-9);
    }

    public function testWriteCasesTheStageRefusesAreSkippedAndCostNothing(): void
    {
        Config::overrideSettingForTest('AI.evalSuite.allowWriteCases', false);
        $agentEvalRunEstimateService = new AgentEvalRunEstimateServiceWithHistoryDouble();
        $agentEvalRunEstimateService->planTask('catalog.list', null, 'call');
        $agentEvalRunEstimateService->planTask('catalog.edit', null, 'call', true);
        $agentEvalRunEstimateService->caseCostHistory = ['catalog.list||call' => 0.02, 'catalog.edit||call' => 5.0];

        $agentEvalRunEstimate = $agentEvalRunEstimateService->estimateSelection(AgentEvalRunSelection::fromFilters(['tools'], [], ['call']));

        self::assertSame([2, 1, 1, 1], [$agentEvalRunEstimate->plannedCaseRuns, $agentEvalRunEstimate->writingCaseRuns, $agentEvalRunEstimate->skippedCaseRuns, $agentEvalRunEstimate->countStartedCaseRuns()]);
        self::assertStringContainsString('AI.evalSuite.allowWriteCases is false', (string)$agentEvalRunEstimate->writeCasesRefusalReason);
        self::assertEqualsWithDelta(0.02, $agentEvalRunEstimate->costInUSD, 1e-9);
    }

    public function testTheCapPresetsLieAboveTheEstimateOrTheTopOfItsRange(): void
    {
        Config::overrideSettingForTest('AI.evalSuite.capPresetPercents', [50, 10, 0, 'x']);
        $agentEvalRunEstimateService = new AgentEvalRunEstimateServiceWithHistoryDouble();
        $agentEvalRunEstimateService->planTask('catalog.list', null, 'call');
        $agentEvalRunEstimateService->caseCostHistory = ['catalog.list||call' => 10.0];

        $withoutRange = $agentEvalRunEstimateService->estimateSelection(AgentEvalRunSelection::fromFilters(['tools'], [], ['call']));
        $presetCaps = [];
        foreach ($withoutRange->capPresets->getElements() as $agentEvalRunCapPreset) {
            $presetCaps[$agentEvalRunCapPreset->percentAboveEstimate] = $agentEvalRunCapPreset->capInUSD;
        }
        self::assertSame([10 => 11.0, 50 => 15.0], $presetCaps, 'invalid percents dropped, ascending');

        $agentEvalRunEstimateService->rangeMinInUSD = 8.0;
        $agentEvalRunEstimateService->rangeMaxInUSD = 12.0;
        $withRange = $agentEvalRunEstimateService->estimateSelection(AgentEvalRunSelection::fromFilters(['tools'], [], ['call']));
        self::assertSame(12.0, $withRange->getCostToCoverInUSD());
        self::assertSame(13.2, $withRange->capPresets->first()?->capInUSD);
    }

    public function testNoCapPresetLiesAboveTheHighestCapAllowedAndAnEstimateAboveItBlocksTheStart(): void
    {
        $agentEvalRunEstimateService = new AgentEvalRunEstimateServiceWithHistoryDouble();
        $agentEvalRunEstimateService->planTask('catalog.list', null, 'call');
        $agentEvalRunEstimateService->caseCostHistory = ['catalog.list||call' => 4.0];
        $selection = AgentEvalRunSelection::fromFilters(['tools'], [], ['call']);

        $unbounded = $agentEvalRunEstimateService->estimateSelection($selection);
        self::assertNull($unbounded->maxCapInUSD, 'no application setting: no maximum (the package default of a console run does not bound it)');
        self::assertSame([4.4, 5.0, 6.0], $this->capsOf($unbounded));

        Config::overrideSettingForTest(AgentEvalRunCostsService::MAX_COST_SETTING, 5.0);
        $boundedByRunLimit = $agentEvalRunEstimateService->estimateSelection($selection);
        self::assertSame(5.0, $boundedByRunLimit->maxCapInUSD, 'the application\'s run cost limit bounds the caps');
        self::assertSame([4.4, 5.0], $this->capsOf($boundedByRunLimit), 'the share above the limit is left out, the limit itself is a preset already');
        self::assertTrue($boundedByRunLimit->isStartable());

        Config::overrideSettingForTest('AI.evalSuite.adminStartMaxCapInUSD', 5.5);
        $boundedBySetting = $agentEvalRunEstimateService->estimateSelection($selection);
        self::assertSame(5.5, $boundedBySetting->maxCapInUSD, 'the admin setting wins over the run limit');
        self::assertSame([4.4, 5.0, 5.5], $this->capsOf($boundedBySetting), 'one preset at exactly the highest cap');

        Config::overrideSettingForTest('AI.evalSuite.adminStartMaxCapInUSD', 0);
        self::assertNull($agentEvalRunEstimateService->estimateSelection($selection)->maxCapInUSD, '0 = no maximum');

        Config::overrideSettingForTest('AI.evalSuite.adminStartMaxCapInUSD', 3.0);
        $aboveMaximum = $agentEvalRunEstimateService->estimateSelection($selection);
        self::assertSame([], $this->capsOf($aboveMaximum), 'no cap can cover it: no preset');
        self::assertTrue($aboveMaximum->blockers->hasCode(AgentEvalRunStartRefusedException::CODE_ESTIMATE_ABOVE_MAXIMUM_CAP));
        self::assertFalse($aboveMaximum->isStartable());
    }

    /** @return float[] */
    protected function capsOf(\DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimate $agentEvalRunEstimate): array
    {
        $caps = [];
        foreach ($agentEvalRunEstimate->capPresets->getElements() as $agentEvalRunCapPreset) {
            $caps[] = $agentEvalRunCapPreset->capInUSD;
        }
        return $caps;
    }

    public function testTheBlockersNameWhyAStartWouldBeRefused(): void
    {
        $agentEvalRunEstimateService = new AgentEvalRunEstimateServiceWithHistoryDouble();
        $agentEvalRunEstimateService->jobColumnsAvailable = false;
        $agentEvalRunEstimateService->usageLogEnabled = false;

        $emptyEstimate = $agentEvalRunEstimateService->estimateSelection(AgentEvalRunSelection::fromFilters(['tools'], [], []));
        $blockerCodes = [];
        foreach ($emptyEstimate->blockers->getElements() as $agentEvalRunEstimateBlocker) {
            $blockerCodes[] = $agentEvalRunEstimateBlocker->code;
        }
        self::assertSame(['eval_run_schema_missing', 'usage_log_off', 'nothing_to_run'], $blockerCodes);
        self::assertFalse($emptyEstimate->isStartable());

        $agentEvalRunEstimateService->planRefusal = AgentEvalRunStartRefusedException::withCode(AgentEvalRunStartRefusedException::CODE_UNKNOWN_MODEL, AgentEvalRunRefusalTexts::UNKNOWN_MODEL_MESSAGE);
        $refusedPlan = $agentEvalRunEstimateService->estimateSelection(AgentEvalRunSelection::fromFilters(['tools'], ['VENDOR.UNKNOWN'], []));
        self::assertTrue($refusedPlan->blockers->hasCode('unknown_model'));
        self::assertSame(0, $refusedPlan->plannedCaseRuns);
    }

    public function testAnUnreadableHistoryPricesEveryCaseRunAtTheDefault(): void
    {
        Config::overrideSettingForTest(AgentEvalRunCostsService::UNMEASURED_CASE_COST_SETTING, 1.0);
        $agentEvalRunEstimateService = new AgentEvalRunEstimateServiceWithHistoryDouble();
        $agentEvalRunEstimateService->planTask('catalog.list', null, 'call');
        $agentEvalRunEstimateService->planTask('catalog.edit', null, 'judge');
        $agentEvalRunEstimateService->caseCostHistory = ['catalog.list||call' => 0.01];
        $agentEvalRunEstimateService->historyReadFails = true;
        $agentEvalRunEstimateService->rangeMaxInUSD = 0.5;

        $agentEvalRunEstimate = $agentEvalRunEstimateService->estimateSelection(AgentEvalRunSelection::fromFilters(['tools'], [], []));

        self::assertFalse($agentEvalRunEstimate->isHistoryReadable);
        $agentLine = $agentEvalRunEstimate->lines->findLine(AgentEvalRunEstimateLine::PART_AGENT);
        self::assertSame([2, 2], [$agentLine?->caseRuns, $agentLine?->defaultCaseRuns]);
        self::assertEqualsWithDelta(2.0 + AgentEvalRunCostsService::FALLBACK_JUDGE_COST_PER_CASE_IN_USD, $agentEvalRunEstimate->costInUSD, 1e-9);
        self::assertNull($agentEvalRunEstimate->rangeMaxInUSD, 'no range from a history that cannot be read');
        self::assertGreaterThanOrEqual($agentEvalRunEstimate->costInUSD, $agentEvalRunEstimate->capPresets->first()?->capInUSD, 'the cap must cover the default prices');
    }
}
