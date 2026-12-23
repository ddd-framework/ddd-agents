<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval\Runs;

use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelectedCaseRun;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelectedCaseRuns;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunAlreadyRunningException;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunStartRefusedException;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * The start of an admin run refuses in a fixed order — the job columns, the usage log, the cap, the plan, the cap
 * against the estimate, the confirmed estimate, the slot — and otherwise writes the run PREPARING in the stage's slot
 * and dispatches its message. The worker refuses a run outside the CLI (START_FAILED) and does nothing for a run it
 * cannot claim. A REPEAT follow-up is the run's own selection; another kind is refused.
 */
class AgentEvalSuiteRunJobsServiceTest extends UnitTestCase
{
    public function testTheStartGatesRefuseInTheirOrder(): void
    {
        $agentEvalSuiteRunJobsService = $this->buildJobsServiceWithOneCaseOfOneDollar();
        $agentEvalRunSelection = AgentEvalRunSelection::fromFilters(['tools'], [], ['call']);

        $agentEvalSuiteRunJobsService->jobColumnsAvailable = false;
        $agentEvalSuiteRunJobsService->usageLogEnabled = false;
        self::assertSame('eval_run_schema_missing', $this->findRefusalCode($agentEvalSuiteRunJobsService, $agentEvalRunSelection, null, null));
        $agentEvalSuiteRunJobsService->jobColumnsAvailable = true;
        self::assertSame('usage_log_off', $this->findRefusalCode($agentEvalSuiteRunJobsService, $agentEvalRunSelection, null, null));
        $agentEvalSuiteRunJobsService->usageLogEnabled = true;
        self::assertSame('cap_missing', $this->findRefusalCode($agentEvalSuiteRunJobsService, $agentEvalRunSelection, null, 1.0));
        self::assertSame('cap_missing', $this->findRefusalCode($agentEvalSuiteRunJobsService, $agentEvalRunSelection, 0.0, 1.0));
        self::assertSame('cap_below_estimate', $this->findRefusalCode($agentEvalSuiteRunJobsService, $agentEvalRunSelection, 0.99, 1.0));
        self::assertSame('estimate_changed', $this->findRefusalCode($agentEvalSuiteRunJobsService, $agentEvalRunSelection, 2.0, 1.2));
        self::assertSame('estimate_changed', $this->findRefusalCode($agentEvalSuiteRunJobsService, $agentEvalRunSelection, 2.0, null));
        self::assertSame([], $agentEvalSuiteRunJobsService->dispatchedRunIds, 'nothing started');

        $agentEvalSuiteRunJobsService->suiteRunsServiceDouble->runSlotTaken = true;
        $runHoldingSlot = AgentEvalSuiteRun::newInstance();
        $runHoldingSlot->id = 12;
        $runHoldingSlot->origin = AgentEvalSuiteRun::ORIGIN_CONSOLE;
        $runHoldingSlot->status = AgentEvalSuiteRun::STATUS_RUNNING;
        $runHoldingSlot->startedByAccountId = 3;
        $runHoldingSlot->startedAt = DateTime::fromString('2026-12-23 10:00:00');
        $agentEvalSuiteRunJobsService->runHoldingSlot = $runHoldingSlot;
        try {
            $agentEvalSuiteRunJobsService->startRun($agentEvalRunSelection, 2.0, 1.04, 7);
            self::fail('a taken slot is refused');
        } catch (AgentEvalRunAlreadyRunningException $alreadyRunning) {
            self::assertSame(Response::HTTP_CONFLICT, $alreadyRunning->getCode());
            self::assertSame('eval_run_already_running', $alreadyRunning->refusalCode);
            self::assertSame(12, $alreadyRunning->evalRunId);
            self::assertSame('eval run #12 (CONSOLE, started by account 3, since 2026-12-23 10:00 UTC, RUNNING)', $alreadyRunning->describeRunningRun());
        }
        self::assertSame([], $agentEvalSuiteRunJobsService->dispatchedRunIds);
    }

    public function testACapAboveTheHighestCapAllowedIsRefusedAndAnEstimateAboveItBlocksTheStart(): void
    {
        $agentEvalSuiteRunJobsService = $this->buildJobsServiceWithOneCaseOfOneDollar();
        $agentEvalRunSelection = AgentEvalRunSelection::fromFilters(['tools'], [], ['call']);
        Config::overrideSettingForTest('AI.evalSuite.adminStartMaxCapInUSD', 1.5);
        try {
            self::assertSame('cap_above_maximum', $this->findRefusalCode($agentEvalSuiteRunJobsService, $agentEvalRunSelection, 2.0, 1.0));
            self::assertSame('cap_below_estimate', $this->findRefusalCode($agentEvalSuiteRunJobsService, $agentEvalRunSelection, 0.99, 1.0), 'a cap within the maximum is checked against the estimate');
            self::assertSame(1.5, $agentEvalSuiteRunJobsService->buildRunEnvironment()->maxCapInUSD, 'the start screen learns the maximum');

            Config::overrideSettingForTest('AI.evalSuite.adminStartMaxCapInUSD', 0.5);
            self::assertSame('estimate_above_maximum_cap', $this->findRefusalCode($agentEvalSuiteRunJobsService, $agentEvalRunSelection, 0.5, 1.0));
            self::assertSame([], $agentEvalSuiteRunJobsService->dispatchedRunIds, 'nothing started');

            Config::overrideSettingForTest('AI.evalSuite.adminStartMaxCapInUSD', 1.5);
            $agentEvalSuiteRun = $agentEvalSuiteRunJobsService->startRun($agentEvalRunSelection, 1.5, 1.0, 7);
            self::assertSame(1.5, $agentEvalSuiteRun->maxCostInUSD, 'a cap of exactly the maximum starts');
        } finally {
            Config::resetSettingOverridesForTest();
        }
    }

    public function testAStartWithinTheToleranceWritesThePreparingRunAndDispatchesIt(): void
    {
        $agentEvalSuiteRunJobsService = $this->buildJobsServiceWithOneCaseOfOneDollar();
        $agentEvalRunSelection = AgentEvalRunSelection::fromFilters(['tools'], [], ['call']);

        $agentEvalSuiteRun = $agentEvalSuiteRunJobsService->startRun($agentEvalRunSelection, 1.5, 1.04, 7, 3);

        self::assertSame(41, $agentEvalSuiteRun->id);
        self::assertSame(AgentEvalSuiteRun::STATUS_PREPARING, $agentEvalSuiteRun->status);
        self::assertSame(AgentEvalSuiteRun::ORIGIN_ADMIN, $agentEvalSuiteRun->origin);
        self::assertSame(AgentEvalSuiteRun::DEFAULT_RUN_SLOT, $agentEvalSuiteRun->activeRunSlot);
        self::assertSame([7, 1.5, 1.0, 1, 3], [$agentEvalSuiteRun->startedByAccountId, $agentEvalSuiteRun->maxCostInUSD, $agentEvalSuiteRun->estimatedCostInUSD, $agentEvalSuiteRun->casesPlanned, $agentEvalSuiteRun->followUpOfAgentEvalSuiteRunId]);
        self::assertSame($agentEvalRunSelection->buildSignature(), $agentEvalSuiteRun->selectionSignature);
        self::assertSame(1.0, $agentEvalSuiteRun->costEstimate?->costInUSD);
        self::assertSame([41], $agentEvalSuiteRunJobsService->dispatchedRunIds);
    }

    public function testAnEstimateBlockerRefusesWithItsCodeAndTheFreshEstimate(): void
    {
        $agentEvalSuiteRunJobsService = $this->buildJobsServiceWithOneCaseOfOneDollar();
        $agentEvalSuiteRunJobsService->estimateServiceDouble->plannedTasks = null;
        try {
            $agentEvalSuiteRunJobsService->startRun(AgentEvalRunSelection::fromFilters(['tools'], [], []), 5.0, 0.0, 7);
            self::fail('an empty plan is refused');
        } catch (AgentEvalRunStartRefusedException $startRefused) {
            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $startRefused->getCode());
            self::assertSame('nothing_to_run', $startRefused->refusalCode);
            self::assertSame(0, $startRefused->estimate?->plannedCaseRuns);
        }
    }

    public function testTheWorkerRefusesARunOutsideTheCliAndLeavesARunItCannotClaim(): void
    {
        $agentEvalSuiteRunJobsService = $this->buildJobsServiceWithOneCaseOfOneDollar();
        $agentEvalSuiteRunJobsService->runningInCli = false;
        $agentEvalSuiteRunJobsService->runClaimedRunInWorker(41);
        self::assertSame(['41:START_FAILED:ABORTED'], $agentEvalSuiteRunJobsService->abortedRuns, 'the message ran in the web request: not routed');
        self::assertSame([], $agentEvalSuiteRunJobsService->claimedRunIds);
        self::assertSame([], $agentEvalSuiteRunJobsService->childProcessRunIds);

        $agentEvalSuiteRunJobsService->runningInCli = true;
        $agentEvalSuiteRunJobsService->claimSucceeds = false;
        $agentEvalSuiteRunJobsService->runClaimedRunInWorker(41);
        self::assertSame([41], $agentEvalSuiteRunJobsService->claimedRunIds);
        self::assertSame([], $agentEvalSuiteRunJobsService->childProcessRunIds, 'a redelivery or a cancelled run starts nothing');

        $agentEvalSuiteRunJobsService->claimSucceeds = true;
        $agentEvalSuiteRunJobsService->runClaimedRunInWorker(41);
        self::assertSame([41], $agentEvalSuiteRunJobsService->childProcessRunIds);
    }

    public function testARepeatIsTheRunsSelectionAndAnotherKindIsRefused(): void
    {
        $agentEvalSuiteRunJobsService = $this->buildJobsServiceWithOneCaseOfOneDollar();
        $agentEvalSuiteRun = AgentEvalSuiteRun::newInstance();
        $agentEvalSuiteRun->id = 9;
        $agentEvalSuiteRun->selection = AgentEvalRunSelection::fromFilters(['tools'], ['VENDOR.MODEL_A'], ['judge']);
        self::assertSame($agentEvalSuiteRun->selection, $agentEvalSuiteRunJobsService->buildFollowUpSelection($agentEvalSuiteRun, 'repeat'));
        $this->expectException(BadRequestException::class);
        $agentEvalSuiteRunJobsService->buildFollowUpSelection($agentEvalSuiteRun, 'LATER');
    }

    public function testACaseRunSelectionKeepsTheDefaultModelBesideNamedOnes(): void
    {
        $agentEvalRunSelectedCaseRuns = AgentEvalRunSelectedCaseRuns::newInstance();
        $defaultModelCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.list', null, 'call');
        $agentEvalRunSelectedCaseRuns->add($defaultModelCaseRun);
        $namedModelCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.list', 'VENDOR.MODEL_A', 'call');
        $agentEvalRunSelectedCaseRuns->add($namedModelCaseRun);
        $agentEvalRunSelection = AgentEvalRunSelection::forCaseRuns($agentEvalRunSelectedCaseRuns);
        self::assertSame(['VENDOR.MODEL_A', 'default'], $agentEvalRunSelection->modelNames);
        self::assertSame(['VENDOR.MODEL_A', null], $agentEvalRunSelection->getPlannedModelNames());
        self::assertSame(2, $agentEvalRunSelection->countCaseRuns());
    }

    protected function buildJobsServiceWithOneCaseOfOneDollar(): AgentEvalSuiteRunJobsServiceWithoutDatabaseDouble
    {
        $agentEvalSuiteRunJobsService = new AgentEvalSuiteRunJobsServiceWithoutDatabaseDouble();
        $agentEvalSuiteRunJobsService->estimateServiceDouble = new AgentEvalRunEstimateServiceWithHistoryDouble();
        $agentEvalSuiteRunJobsService->estimateServiceDouble->planTask('catalog.list', null, 'call');
        $agentEvalSuiteRunJobsService->estimateServiceDouble->caseCostHistory = ['catalog.list||call' => 1.0];
        $agentEvalSuiteRunJobsService->suiteRunsServiceDouble = new AgentEvalSuiteRunsServiceOpeningDouble();
        return $agentEvalSuiteRunJobsService;
    }

    protected function findRefusalCode(AgentEvalSuiteRunJobsServiceWithoutDatabaseDouble $agentEvalSuiteRunJobsService, AgentEvalRunSelection $agentEvalRunSelection, ?float $maxCostInUSD, ?float $confirmedEstimatedCostInUSD): string
    {
        try {
            $agentEvalSuiteRunJobsService->startRun($agentEvalRunSelection, $maxCostInUSD, $confirmedEstimatedCostInUSD, 7);
        } catch (AgentEvalRunStartRefusedException $startRefused) {
            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $startRefused->getCode());
            return $startRefused->refusalCode;
        }
        return 'started';
    }
}
