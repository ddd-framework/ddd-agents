<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Eval;

use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteSchedule;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTasks;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCase;
use DDD\Domain\AI\Services\Eval\AgentEvalResultFilesService;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRunningCase;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRunState;
use DDD\Tests\Agents\Domain\AI\Services\Eval\AgentEvalResultFilesTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * A case whose child the stop ended before it left a result did not run: its row is NOT_RUN with the reason "run
 * stopped" (a rest run runs it again), it is not charged the default unit and it is not counted as finished. A child
 * that left no result without a stop (a crash) stays an error and is charged. The live progress counts as finished
 * only the case runs with a verdict; the ones not run and skipped stand apart.
 */
class AgentEvalSuiteCaseEndedByStopTest extends AgentEvalResultFilesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->replaceService(AgentEvalResultFilesService::class, new AgentEvalResultFilesServiceInTestFolderDouble($this->resultsDirectory));
    }

    public function testARunningCaseEndedByTheStopIsNotRunAndNotCharged(): void
    {
        $probeCommand = new AgentEvalSuiteProbeCommand('app:agent:eval-suite');
        $probeCommand->requestStopBeforeTheRun();
        $agentEvalSuiteRunState = $this->buildRunStateWithEndedChildren(4);
        $agentEvalSuiteRunState->stopRequestedOnLiveRun = true;

        $probeCommand->exposeCollectFinishedCases($this->buildInput(), new BufferedOutput(), $agentEvalSuiteRunState);

        $rows = $agentEvalSuiteRunState->rowsByRun->buildAllRows()->getElements();
        self::assertCount(4, $rows);
        foreach ($rows as $agentEvalCaseRow) {
            self::assertSame(AgentEvalSuiteCase::VERDICT_NOT_RUN, AgentEvalSuiteCase::fromEvalCaseRow($agentEvalCaseRow)->verdict);
            self::assertTrue($agentEvalCaseRow->isNotRunForStop());
            self::assertNull($agentEvalCaseRow->getValue('error'));
            self::assertNull($agentEvalCaseRow->getValue(AgentEvalRunCosts::ROW_KEY), 'an unmeasured case ended by the stop is not charged');
            self::assertStringStartsWith(AgentEvalNotApplicableReason::RUN_STOPPED_PREFIX, (string)$agentEvalCaseRow->getValue('notApplicableDetail'));
            self::assertStringContainsString('stop requested on the run, ended while it ran', (string)$agentEvalCaseRow->getValue('notApplicableDetail'));
        }
        self::assertSame(0, $agentEvalSuiteRunState->runningCases->count());

        $agentEvalSuiteRunProgress = $probeCommand->exposeBuildLiveRunProgress($agentEvalSuiteRunState);
        self::assertSame(0, $agentEvalSuiteRunProgress->casesFinished, 'a case run not run is not finished');
        self::assertSame(4, $agentEvalSuiteRunProgress->casesNotRun);
        self::assertSame(0, $agentEvalSuiteRunProgress->casesErrored);
        self::assertSame(0.0, $agentEvalSuiteRunProgress->chargedCostInUSD);
        self::assertSame(0.0, $agentEvalSuiteRunProgress->costSoFarInUSD);
    }

    public function testAChildWithoutAResultAndWithoutAStopStaysAnErrorAndIsCharged(): void
    {
        $probeCommand = new AgentEvalSuiteProbeCommand('app:agent:eval-suite');
        $agentEvalSuiteRunState = $this->buildRunStateWithEndedChildren(1);

        $probeCommand->exposeCollectFinishedCases($this->buildInput(), new BufferedOutput(), $agentEvalSuiteRunState);

        $agentEvalCaseRow = $agentEvalSuiteRunState->rowsByRun->buildAllRows()->first();
        self::assertInstanceOf(AgentEvalCaseRow::class, $agentEvalCaseRow);
        self::assertSame(AgentEvalSuiteCase::VERDICT_ERROR, AgentEvalSuiteCase::fromEvalCaseRow($agentEvalCaseRow)->verdict);
        self::assertSame(1, $agentEvalCaseRow->getValue(AgentEvalRunCosts::ROW_KEY)['chargedCases'] ?? null);

        $agentEvalSuiteRunProgress = $probeCommand->exposeBuildLiveRunProgress($agentEvalSuiteRunState);
        self::assertSame(1, $agentEvalSuiteRunProgress->casesFinished);
        self::assertSame(1, $agentEvalSuiteRunProgress->casesErrored);
        self::assertGreaterThan(0.0, $agentEvalSuiteRunProgress->chargedCostInUSD);
        self::assertSame($agentEvalSuiteRunProgress->chargedCostInUSD, $agentEvalSuiteRunProgress->costSoFarInUSD, 'the cost so far holds the charged amount once');
    }

    public function testTheProgressCountsOnlyCaseRunsWithAVerdictAsFinished(): void
    {
        $probeCommand = new AgentEvalSuiteProbeCommand('app:agent:eval-suite');
        $agentEvalSuiteRunState = $this->buildRunStateWithEndedChildren(0);
        $rowsByOutcome = [
            AgentEvalCaseRow::fromArray(['passed' => true]),
            AgentEvalCaseRow::buildFailedWithError([], 'boom'),
            AgentEvalCaseRow::buildNotApplicable([], AgentEvalNotApplicableReason::buildRunStoppedReason('stop requested')),
            AgentEvalCaseRow::buildNotApplicable([], AgentEvalNotApplicableReason::buildRunStoppedReason('stop requested')),
        ];
        foreach ($rowsByOutcome as $rowIndex => $agentEvalCaseRow) {
            $agentEvalSuiteTask = $this->buildTask('counted-' . $rowIndex);
            $agentEvalCaseRow->stampTask($agentEvalSuiteTask, 1.0);
            $agentEvalSuiteRunState->rowsByRun->addRowOfTask($agentEvalSuiteTask, $agentEvalCaseRow);
        }

        $agentEvalSuiteRunProgress = $probeCommand->exposeBuildLiveRunProgress($agentEvalSuiteRunState);

        self::assertSame(2, $agentEvalSuiteRunProgress->casesFinished);
        self::assertSame(1, $agentEvalSuiteRunProgress->casesPassed);
        self::assertSame(1, $agentEvalSuiteRunProgress->casesErrored);
        self::assertSame(2, $agentEvalSuiteRunProgress->casesNotRun);
    }

    /** A run state whose `$endedChildCount` running cases have children that ended without a result file. */
    protected function buildRunStateWithEndedChildren(int $endedChildCount): AgentEvalSuiteRunState
    {
        $suiteDirectory = $this->resultsDirectory . '/suite-stopped';
        mkdir($suiteDirectory, 0775, true);
        $agentEvalSuiteRunState = AgentEvalSuiteRunState::forQueue(AgentEvalSuiteTasks::newInstance(), AgentEvalSuiteSchedule::forProcesses(4), $suiteDirectory, [], 0);
        $agentEvalSuiteRunState->totalTasks = $endedChildCount;
        for ($childIndex = 0; $childIndex < $endedChildCount; $childIndex++) {
            $endedChild = new ScriptedChildProcessDouble();
            $agentEvalSuiteRunningCase = AgentEvalSuiteRunningCase::forStartedProcess($this->buildTask('running-' . $childIndex), $endedChild, microtime(true) - 5.0, $suiteDirectory . '/.result-missing-' . $childIndex . '.json');
            $agentEvalSuiteRunState->runningCases->add($agentEvalSuiteRunningCase);
        }
        return $agentEvalSuiteRunState;
    }

    protected function buildTask(string $caseId): AgentEvalSuiteTask
    {
        $agentEvalSuiteTask = AgentEvalSuiteTask::newInstance();
        $agentEvalSuiteTask->caseId = $caseId;
        $agentEvalSuiteTask->suite = 'tools';
        $agentEvalSuiteTask->flavor = 'call';
        $agentEvalSuiteTask->modelName = 'default';
        $agentEvalSuiteTask->taskId = 'default|call|tools|' . $caseId;
        return $agentEvalSuiteTask;
    }

    protected function buildInput(): ArrayInput
    {
        $probeCommand = new AgentEvalSuiteProbeCommand('app:agent:eval-suite');
        $arrayInput = new ArrayInput(['--json' => true], $probeCommand->getDefinition());
        return $arrayInput;
    }
}
