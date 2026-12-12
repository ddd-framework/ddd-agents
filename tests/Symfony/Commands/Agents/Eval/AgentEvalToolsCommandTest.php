<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Eval;

use Symfony\Component\Console\Output\BufferedOutput;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTasks;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRunningCases;
use DDD\Symfony\Commands\Agents\AgentEvalToolsCommand;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRows;
use DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use DDD\Symfony\Commands\Agents\AgentEvalConsoleCommand;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Services\AIModelsService;
use ReflectionMethod;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRunningCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use DDD\Domain\AI\Entities\Evals\AgentEvalArms;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunSummary;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\AI\Services\Eval\AgentEvalJudgedRunService;
use DDD\Domain\AI\Services\Eval\AgentEvalResultFilesService;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalToolsRunSettings;
use DDD\Tests\Agents\Domain\AI\Services\Eval\AgentEvalResultFilesTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use ReflectionProperty;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The tools evaluation keeps what its readers read: the files of a run in child processes (one case file per case run,
 * `<caseId>[.rep<k>].json`, the case file the stored format of `Fixtures/ResultFiles/tools-case-file.rep2.json`, and
 * `_summary.json` without the message traces), the `repetition` of a row and `metrics.repetitions`, the rows a parent
 * writes for a child that ran into its ceiling or printed nothing, the record of the run with its stored options, the
 * command line of a child, the SKIP / N/A lines and the not-applicable row of the run in this process, and the lines of
 * the report. Every expected text below is the current command's format string (or literal row) applied to the
 * figures of the test; the child processes print scripted documents and no model is called.
 */
class AgentEvalToolsCommandTest extends AgentEvalResultFilesTestCase
{
    /** @var string The case of the stored case file of the fixture input */
    public const string STORED_CASE_ID = 'catalog.last-7-days/über';

    /**
     * The results folder of the test, with a resource group and an exclusive fixture that no case of the test names: a
     * configured list that is empty would make the configuration read the module's file again, which names another
     * results folder.
     */
    protected function setResultsDirectoryConfigValue(?string $resultsDirectory): void
    {
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $configValues = $configTree->isInitialized() ? (array)$configTree->getValue() : [];
        $configValues['AI']['evalSuite'] = [
            'resultsDirectory' => $resultsDirectory,
            'resourceGroupByFixture' => ['Unrelated.Fixture' => 'unrelated'],
            'exclusiveFixtures' => ['Unrelated.Fixture'],
        ];
        $configTree->setValue(null, $configValues);
    }

    public function testARepeatedRunWritesACaseFilePerRunTheSummaryAndTheRecord(): void
    {
        $childDocument = ['total' => 1, 'cases' => [$this->readFixtureInput()['caseRowOfChild']]];
        $probeCommand = new AgentEvalToolsProbeCommand();
        $probeCommand->childDocumentFile = $this->writeTemporaryJsonFile('child-document.json', $childDocument);
        $fixturePath = $this->writeFixture([['id' => self::STORED_CASE_ID, 'prompt' => 'catalog of the last week', 'agentSpaceId' => 7, 'access' => 'read', 'expect' => ['tool' => 'searchCatalog']]]);

        $commandTester = $this->runProbeCommand($probeCommand, ['--fixture' => $fixturePath, '--repeat' => '2', '--no-prune' => true, '--json' => true]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $runDirectories = glob($this->resultsDirectory . '/*-default-all', GLOB_ONLYDIR) ?: [];
        self::assertCount(1, $runDirectories, 'one run folder, named by date, model and scope');
        $runDirectory = $runDirectories[0];
        self::assertFileEquals(self::FIXTURE_DIRECTORY . '/tools-case-file.rep2.json', $runDirectory . '/catalog.last-7-days_ber.rep2.json');
        $firstRunRow = json_decode((string)file_get_contents($runDirectory . '/catalog.last-7-days_ber.rep1.json'), true);
        self::assertSame(1, $firstRunRow['repetition']);
        self::assertSame('repetition', array_key_last($firstRunRow), 'the repetition is appended to the child\'s row');

        $summaryDocument = json_decode((string)file_get_contents($runDirectory . '/' . AgentEvalResultFilesService::SUMMARY_FILE_NAME), true);
        self::assertSame(['total', 'passed', 'notApplicable', 'model', 'flavor', 'arms', 'repeat', 'metrics', 'cases'], array_keys($summaryDocument));
        self::assertSame([2, 2, 0, null, 'call', [], 2], [$summaryDocument['total'], $summaryDocument['passed'], $summaryDocument['notApplicable'], $summaryDocument['model'], $summaryDocument['flavor'], $summaryDocument['arms'], $summaryDocument['repeat']]);
        self::assertSame([['case' => self::STORED_CASE_ID, 'runs' => 2, 'passed' => 2, 'errors' => 0, 'passRate' => 1]], $summaryDocument['metrics']['repetitions']);
        self::assertSame([1, 2], $this->sortedRepetitionsOf($summaryDocument['cases']));
        foreach ($summaryDocument['cases'] as $summaryCaseRow) {
            self::assertArrayNotHasKey('messages', $summaryCaseRow, 'the case file holds the trace, the summary does not');
        }

        $printedDocument = json_decode($commandTester->getDisplay(), true);
        self::assertSame(array_keys($summaryDocument), array_keys($printedDocument), '--json prints the result document');
        self::assertArrayHasKey('messages', $printedDocument['cases'][0], 'the printed document carries the traces');

        $storedRun = $probeCommand->suiteRunsServiceDouble->insertedAgentEvalSuiteRun;
        self::assertNotNull($storedRun);
        self::assertSame('app:agent:eval-tools', $storedRun->command);
        self::assertSame('all', $storedRun->suiteLabel);
        self::assertSame(basename($runDirectory), $storedRun->logDirectoryName);
        self::assertSame(['model' => null, 'flavor' => 'call', 'arms' => [], 'repeat' => 2, 'skill' => null, 'case' => null], $storedRun->getRunOptions()->toArray());
    }

    /**
     * A child that ended just under its ceiling but is polled just after it keeps its result: the ceiling counts only
     * while the child runs. A child that still runs past its ceiling is a timed-out row; one within it is no row yet.
     */
    public function testTheCeilingIsCheckedOnlyWhileTheChildRuns(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $agentEvalSuiteTask = AgentEvalSuiteTask::newInstance();
        $agentEvalSuiteTask->caseId = 'catalog.late-poll';
        $agentEvalSuiteTask->timeoutSeconds = 60;
        $endedChild = new ScriptedChildProcessDouble();
        $endedChild->ceilingPassed = true;
        $endedChild->printedOutput = 'noise {"cases":[{"case":"catalog.late-poll","passed":true}]}';
        $runningChild = new ScriptedChildProcessDouble();
        $runningChild->running = true;
        $overdueChild = new ScriptedChildProcessDouble();
        $overdueChild->running = true;
        $overdueChild->ceilingPassed = true;

        $findRowOfFinishedChild = new ReflectionMethod($probeCommand, 'findRowOfFinishedChild');
        $endedRow = $findRowOfFinishedChild->invoke($probeCommand, AgentEvalSuiteRunningCase::forStartedProcess($agentEvalSuiteTask, $endedChild, 0.0, ''));
        $runningRow = $findRowOfFinishedChild->invoke($probeCommand, AgentEvalSuiteRunningCase::forStartedProcess($agentEvalSuiteTask, $runningChild, 0.0, ''));
        $overdueRow = $findRowOfFinishedChild->invoke($probeCommand, AgentEvalSuiteRunningCase::forStartedProcess($agentEvalSuiteTask, $overdueChild, 0.0, ''));

        self::assertSame(['case' => 'catalog.late-poll', 'passed' => true], $endedRow?->toArray(), 'an ended child keeps its result');
        self::assertSame(0, $endedChild->ceilingChecks);
        self::assertNull($runningRow);
        self::assertSame(1, $runningChild->ceilingChecks);
        self::assertSame(AgentEvalCaseRow::CHILD_PROCESS_TIMED_OUT_ERROR, $overdueRow?->getError());
    }

    /**
     * A stop of a run in child processes, as in eval-suite: the queue is dropped and the line says so, a reading case is
     * ended, a writing case finishes and restores; a second signal ends the writing case too.
     */
    public function testAStopDropsTheQueueEndsReadingCasesAndLetsWritesFinishUntilASecondSignal(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $runSettings = AgentEvalToolsRunSettings::newInstance();
        $readingChild = new ScriptedChildProcessDouble();
        $readingChild->running = true;
        $writingChild = new ScriptedChildProcessDouble();
        $writingChild->running = true;
        $runningCases = AgentEvalSuiteRunningCases::newInstance();
        $readingCase = AgentEvalSuiteRunningCase::forStartedProcess($this->buildTaskWithAccess('catalog.read', AgentEvalSuiteTask::ACCESS_READ), $readingChild, 0.0, '');
        $writingCase = AgentEvalSuiteRunningCase::forStartedProcess($this->buildTaskWithAccess('catalog.write', AgentEvalSuiteTask::ACCESS_WRITE), $writingChild, 0.0, '');
        $runningCases->add($readingCase);
        $runningCases->add($writingCase);
        $queuedTasks = AgentEvalSuiteTasks::newInstance();
        $firstQueuedTask = $this->buildTaskWithAccess('catalog.queued-1', AgentEvalSuiteTask::ACCESS_READ);
        $secondQueuedTask = $this->buildTaskWithAccess('catalog.queued-2', AgentEvalSuiteTask::ACCESS_READ);
        $queuedTasks->add($firstQueuedTask);
        $queuedTasks->add($secondQueuedTask);
        $applyStopRequests = new ReflectionMethod($probeCommand, 'applyStopRequestsToChildProcesses');
        $output = new BufferedOutput();

        $applyStopRequests->invoke($probeCommand, $runSettings, $output, $this->resultsDirectory . '/no-run', $queuedTasks, $runningCases);
        self::assertSame(2, $queuedTasks->count(), 'nothing without a stop');
        self::assertSame(0, $readingChild->stopCalls);

        $probeCommand->requestStop();
        $applyStopRequests->invoke($probeCommand, $runSettings, $output, $this->resultsDirectory . '/no-run', $queuedTasks, $runningCases);
        self::assertSame(0, $queuedTasks->count());
        self::assertStringContainsString('Stop requested — 2 queued case(s) dropped', $output->fetch());
        self::assertSame(1, $readingChild->stopCalls);
        self::assertSame(0, $writingChild->stopCalls, 'a write finishes and restores');

        $probeCommand->handleSignal(15);
        $applyStopRequests->invoke($probeCommand, $runSettings, $output, $this->resultsDirectory . '/no-run', $queuedTasks, $runningCases);
        self::assertSame(1, $writingChild->stopCalls, 'a second signal ends the write too');
        if (defined('SIGINT') && defined('SIGTERM')) {
            self::assertSame([constant('SIGINT'), constant('SIGTERM')], $probeCommand->getSubscribedSignals(), 'eval-tools stops gracefully on signals');
        }
    }

    public function testARunThatReachesItsCostLimitLeavesTheRemainingCasesNotRunAndExitsWithItsOwnCode(): void
    {
        $fixturePath = $this->writeFixture([
            ['id' => 'own.first', 'prompt' => 'first', 'agentSpaceId' => 7, 'expect' => ['tool' => 'searchCatalog']],
            ['id' => 'own.second', 'prompt' => 'second', 'agentSpaceId' => 7, 'expect' => ['tool' => 'searchCatalog']],
            ['id' => 'own.third', 'prompt' => 'third', 'agentSpaceId' => 7, 'expect' => ['tool' => 'searchCatalog']],
        ]);
        $resultFile = $this->temporaryDirectory . '/budget/result.json';

        $commandTester = $this->runProbeCommand($this->buildProbeCommandWithCostlyCases(), ['--fixture' => $fixturePath, '--parallel' => '1', '--no-save' => true, '--result-file' => $resultFile, '--max-cost' => '0.01']);

        self::assertSame(AgentEvalConsoleCommand::EXIT_BUDGET_REACHED, $commandTester->getStatusCode(), 'neither success nor failure');
        $resultDocument = json_decode((string)file_get_contents($resultFile), true);
        self::assertSame(['own.first', 'own.second', 'own.third'], array_column($resultDocument['cases'], 'case'));
        self::assertSame(
            [null, 'budgetReached', 'budgetReached'],
            array_map(static fn (array $caseRow): ?string => $caseRow['notApplicableReason'] ?? null, $resultDocument['cases'])
        );
        self::assertSame([1, 1, 2], [$resultDocument['total'], $resultDocument['passed'], $resultDocument['notApplicable']], 'the cases not run are no failures');
        self::assertSame(2, $resultDocument['metrics']['notRunForBudget']);
        self::assertStringContainsString('Budget of 0.01 USD reached after 1 of 3 cases (measured $0.0123); remaining cases not run', $commandTester->getErrorOutput());
        self::assertStringContainsString('TOTAL cost of the run: $0.0123', $commandTester->getDisplay());

        $unlimitedTester = $this->runProbeCommand($this->buildProbeCommandWithCostlyCases(), ['--fixture' => $fixturePath, '--parallel' => '1', '--no-save' => true, '--max-cost' => '0']);
        self::assertSame(Command::SUCCESS, $unlimitedTester->getStatusCode(), '--max-cost=0: no limit, every case runs');
        self::assertStringContainsString('Overall: 3/3 (100%)', $unlimitedTester->getDisplay());
    }

    public function testAFailureOrAJudgeUnavailableCaseKeepsTheRunRedWhenTheCostLimitWasReached(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $resolveExitCode = new ReflectionMethod($probeCommand, 'resolveExitCodeOfRun');
        $notRunRow = AgentEvalCaseRow::buildNotApplicable(['case' => 'left'], AgentEvalNotApplicableReason::buildBudgetReachedReason('budget reached'));
        $exitCodeOf = static function (AgentEvalCaseRow ...$agentEvalCaseRows) use ($probeCommand, $resolveExitCode, $notRunRow): int {
            $rowsOfRun = AgentEvalCaseRows::newInstance();
            foreach ($agentEvalCaseRows as $agentEvalCaseRow) {
                $rowsOfRun->add($agentEvalCaseRow);
            }
            $rowsOfRun->add($notRunRow);
            return $resolveExitCode->invoke($probeCommand, AgentEvalRunSummary::buildForSuite($rowsOfRun, null, 'judge'));
        };

        self::assertSame(AgentEvalConsoleCommand::EXIT_BUDGET_REACHED, $exitCodeOf(AgentEvalCaseRow::fromArray(['case' => 'ok', 'passed' => true])));
        self::assertSame(Command::FAILURE, $exitCodeOf(AgentEvalCaseRow::fromArray(['case' => 'bad', 'passed' => false])));
        self::assertSame(Command::FAILURE, $exitCodeOf(
            AgentEvalCaseRow::fromArray(['case' => 'ok', 'passed' => true]),
            AgentEvalCaseRow::buildNotApplicable(['case' => 'na'], AgentEvalNotApplicableReason::buildJudgeUnavailableReason('empty twice'))
        ), 'J/NA is red, the cost limit does not hide it');
    }

    public function testBetweenChildProcessesTheReachedLimitTurnsTheQueueIntoCasesNotRun(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $runSettings = AgentEvalToolsRunSettings::newInstance();
        $runSettings->maxCostInUSD = 0.01;
        $queuedTasks = AgentEvalSuiteTasks::newInstance();
        $queuedTask = $this->buildTaskWithAccess('catalog.queued', AgentEvalSuiteTask::ACCESS_READ);
        $queuedTasks->add($queuedTask);
        $agentEvalCaseRows = AgentEvalCaseRows::fromRowArrays([['case' => 'catalog.cheap', 'passed' => true, 'costUsd' => 0.004]]);
        $applyCostLimit = new ReflectionMethod($probeCommand, 'applyCostLimitToQueuedTasks');

        $applyCostLimit->invoke($probeCommand, $runSettings, $queuedTasks, $agentEvalCaseRows);
        self::assertSame(1, $queuedTasks->count(), 'below the limit the queue stays');

        $costlyRow = AgentEvalCaseRow::fromArray(['case' => 'catalog.costly', 'passed' => true, 'costUsd' => 0.008]);
        $agentEvalCaseRows->add($costlyRow);
        $applyCostLimit->invoke($probeCommand, $runSettings, $queuedTasks, $agentEvalCaseRows);
        self::assertSame(0, $queuedTasks->count());
        self::assertSame(1, $agentEvalCaseRows->countNotRunForBudget());
        $notRunRow = $agentEvalCaseRows->getElements()[array_key_last($agentEvalCaseRows->getElements())];
        self::assertSame('catalog.queued', $notRunRow->getValue('case'));
    }

    public function testAJudgedRunPrintsItsEstimateAndAsksOnlyOnATerminalWithoutYes(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $confirmEstimate = new ReflectionMethod($probeCommand, 'confirmJudgedRunEstimate');

        $output = new BufferedOutput();
        self::assertTrue($confirmEstimate->invoke($probeCommand, $this->buildEstimateInput($probeCommand, [], false), $output, 10, 20.0), 'no terminal: printed, never asked');
        self::assertStringContainsString('Estimated judge cost: ~$', $output->fetch());
        self::assertTrue(
            $confirmEstimate->invoke($probeCommand, $this->buildEstimateInput($probeCommand, [], true), $output, 10, 20.0),
            'interactive input whose standard input is no terminal (a pipe feeding "n"): never asked, the "n" is not read'
        );
        $probeCommand->standardInputIsTerminal = true;
        self::assertFalse($confirmEstimate->invoke($probeCommand, $this->buildEstimateInput($probeCommand, [], true), $output, 10, 20.0), 'a terminal: the operator declines');
        self::assertTrue($confirmEstimate->invoke($probeCommand, $this->buildEstimateInput($probeCommand, ['--yes' => true], true), $output, 10, 20.0), '--yes: never asked');
        self::assertTrue($confirmEstimate->invoke($probeCommand, $this->buildEstimateInput($probeCommand, [], true), $output, 0, 20.0), 'no judged case: nothing to estimate');
    }

    public function testTheEndOfTheInputAtTheQuestionDeclinesTheJudgedRun(): void
    {
        $probeCommand = $this->buildProbeCommandWithCostlyCases();
        $probeCommand->standardInputIsTerminal = true;
        $fixturePath = $this->writeFixture([['id' => 'own.first', 'prompt' => 'first', 'agentSpaceId' => 7, 'goal' => 'g', 'successRubric' => 'r']]);
        $commandTester = new CommandTester($probeCommand);
        $commandTester->setInputs([]);

        $exitCode = $commandTester->execute(['--fixture' => $fixturePath, '--parallel' => '1', '--no-save' => true, '--judge' => true], ['interactive' => true]);

        self::assertSame(AgentEvalConsoleCommand::EXIT_DECLINED, $exitCode, 'Ctrl-D is no yes');
    }

    public function testADeclinedJudgedRunEndsWithItsOwnCodeAndRunsNothing(): void
    {
        $probeCommand = $this->buildProbeCommandWithCostlyCases();
        $probeCommand->standardInputIsTerminal = true;
        $fixturePath = $this->writeFixture([['id' => 'own.first', 'prompt' => 'first', 'agentSpaceId' => 7, 'goal' => 'g', 'successRubric' => 'r']]);
        $commandTester = new CommandTester($probeCommand);
        $commandTester->setInputs(['n']);

        $exitCode = $commandTester->execute(['--fixture' => $fixturePath, '--parallel' => '1', '--no-save' => true, '--judge' => true], ['interactive' => true]);

        self::assertSame(AgentEvalConsoleCommand::EXIT_DECLINED, $exitCode, 'a decline is no success');
        self::assertStringContainsString('Not started: declined after the cost estimate.', $commandTester->getDisplay());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function provideCostValuesThatAreNoNumber(): array
    {
        return ['a word' => ['none'], 'a decimal comma' => ['2,5'], 'a unit' => ['10$'], 'a currency' => ['20USD'], 'a sign first' => ['$5'], 'empty' => ['']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideCostValuesThatAreNoNumber')]
    public function testAMaxCostThatIsNoNumberIsRefusedBeforeAnythingRuns(string $maxCostValue): void
    {
        $fixturePath = $this->writeFixture([['id' => 'own.first', 'prompt' => 'first', 'agentSpaceId' => 7, 'expect' => ['tool' => 'searchCatalog']]]);

        $commandTester = $this->runProbeCommand($this->buildProbeCommandWithCostlyCases(), ['--fixture' => $fixturePath, '--parallel' => '1', '--no-save' => true, '--max-cost' => $maxCostValue]);

        self::assertSame(Command::INVALID, $commandTester->getStatusCode(), 'never read as "no limit"');
        self::assertStringContainsString("--max-cost must be a number of USD (e.g. 20 or 2.5; 0 = no limit), got '{$maxCostValue}'", $commandTester->getDisplay());
    }

    public function testAQueuedSecondAttemptKeepsItsPaidFirstAttemptWhenTheCostLimitIsReached(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $runSettings = AgentEvalToolsRunSettings::newInstance();
        $runSettings->maxCostInUSD = 0.01;
        $retriedTask = $this->buildTaskWithAccess('catalog.retried', AgentEvalSuiteTask::ACCESS_READ);
        $queuedTasks = AgentEvalSuiteTasks::newInstance();
        $queuedTasks->add($retriedTask);
        $firstAttemptRow = AgentEvalCaseRow::fromArray(['case' => 'catalog.retried', 'passed' => false, 'error' => 'Deadlock found', AgentEvalRunCosts::ROW_KEY => ['agentCostUsd' => 0.02, 'measuredCases' => 1]]);
        $retriedCases = \DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRetriedCases::newInstance();
        $retriedCase = \DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRetriedCase::forFirstAttempt($retriedTask->taskId, 'Deadlock found', $firstAttemptRow);
        $retriedCases->add($retriedCase);
        $agentEvalCaseRows = AgentEvalCaseRows::newInstance();

        (new ReflectionMethod($probeCommand, 'applyCostLimitToQueuedTasks'))->invoke($probeCommand, $runSettings, $queuedTasks, $agentEvalCaseRows, $retriedCases, AgentEvalSuiteTasks::newInstance(), null);

        self::assertSame(0, $queuedTasks->count(), 'the pending first attempt\'s $0.02 counts toward the $0.01 limit');
        self::assertSame(1, $agentEvalCaseRows->count());
        self::assertSame(0, $agentEvalCaseRows->countNotRunForBudget(), 'a case that ran and errored is never "not run"');
        self::assertSame('Deadlock found', $agentEvalCaseRows->first()?->getError());
        self::assertEqualsWithDelta(0.02, AgentEvalRunCosts::fromCaseRows($agentEvalCaseRows)->getTotalCostUsd(), 1e-9, 'its cost stays in the total');
    }

    /**
     * The input of the estimate's confirmation, answering "n" when asked.
     *
     * @param array<string, mixed> $parameters
     */
    protected function buildEstimateInput(AgentEvalToolsProbeCommand $probeCommand, array $parameters, bool $interactive): ArrayInput
    {
        $arrayInput = new ArrayInput($parameters, $probeCommand->getDefinition());
        $arrayInput->setInteractive($interactive);
        $answerStream = fopen('php://memory', 'r+');
        fwrite($answerStream, "n\n");
        rewind($answerStream);
        $arrayInput->setStream($answerStream);
        return $arrayInput;
    }

    /** A probe whose cases of its own shape pass and cost $0.0123 each. */
    protected function buildProbeCommandWithCostlyCases(): AgentEvalToolsProbeCommand
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $probeCommand->runnerServiceDouble = new AgentEvalRunnerServiceWithScriptedApplicabilityDouble();
        $probeCommand->ownShapeRowFields = ['passed' => true, 'totalTokens' => 800, 'costUsd' => 0.0123, 'durationMs' => 1200];
        return $probeCommand;
    }

    protected function buildTaskWithAccess(string $caseId, string $access): AgentEvalSuiteTask
    {
        $agentEvalSuiteTask = AgentEvalSuiteTask::newInstance();
        $agentEvalSuiteTask->caseId = $caseId;
        $agentEvalSuiteTask->taskId = 'default|call|tools|' . $caseId;
        $agentEvalSuiteTask->access = $access;
        return $agentEvalSuiteTask;
    }

    public function testAChildThatRunsIntoItsCeilingOrPrintsNothingIsAFailedRowAndTheRunGoesOn(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $probeCommand->childBehaviourByCaseId = ['slow.case' => AgentEvalToolsProbeCommand::CHILD_OUTLIVES_ITS_CEILING, 'silent.case' => AgentEvalToolsProbeCommand::CHILD_PRINTS_NOTHING];
        $fixturePath = $this->writeFixture([
            ['id' => 'slow.case', 'prompt' => 'slow', 'agentSpaceId' => 7, 'access' => 'read'],
            ['id' => 'silent.case', 'prompt' => 'silent', 'agentSpaceId' => 7, 'access' => 'read'],
            ['id' => 'spaceless.case', 'prompt' => 'which space?', 'access' => 'read'],
            ['id' => 'queue.case', 'prompt' => 'queued', 'agentSpaceId' => 7, 'executionMode' => 'async'],
        ]);

        $commandTester = $this->runProbeCommand($probeCommand, ['--fixture' => $fixturePath, '--parallel' => '2', '--no-prune' => true]);

        self::assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $runDirectory = (glob($this->resultsDirectory . '/*-default-all', GLOB_ONLYDIR) ?: [''])[0];
        $chargedRunCosts = AgentEvalRunCosts::fromArray(['chargedCostUsd' => AgentEvalRunCostsService::DEFAULT_UNMEASURED_CASE_COST_IN_USD, 'chargedCases' => 1])->toArray();
        self::assertEquals(
            ['case' => 'slow.case', 'passed' => false, 'failures' => ["the case's child process exceeded its 600s ceiling and was killed (raise the case's timeoutSeconds when the flow is legitimately that long)"], 'error' => 'child process timed out', AgentEvalRunCosts::ROW_KEY => $chargedRunCosts],
            json_decode((string)file_get_contents($runDirectory . '/slow.case.json'), true),
            'a child without a result is charged, never $0'
        );
        self::assertEquals(['case' => 'silent.case', 'passed' => false, 'error' => 'no parseable JSON from child process', AgentEvalRunCosts::ROW_KEY => $chargedRunCosts], json_decode((string)file_get_contents($runDirectory . '/silent.case.json'), true));
        self::assertStringContainsString('+ charged $2.0000 (estimated: 2 case(s) ended without a result', $commandTester->getDisplay());

        $displayLines = explode("\n", $commandTester->getDisplay());
        self::assertContains(sprintf('  SKIP %-32s no agent space (case or --agentSpaceId) — %s', 'spaceless.case', 'which space?'), $displayLines, 'a case without a scope is named, not dropped');
        self::assertContains(sprintf('  SKIP %-32s %s', 'queue.case', 'async-only case — covered by the job-queue runner (--include-async to force inline)'), $displayLines);
        self::assertContains('Parallel: 2 read-only case(s) @ concurrency 2 + 0 sequential case(s) (edit/memory-flow)', $displayLines);
        self::assertContains('  timed out slow.case', $displayLines);
        self::assertContains('  done silent.case', $displayLines);
        self::assertContains('Overall: 0/2 (0%)', $displayLines);
        self::assertContains('Saved: ' . $runDirectory . '/', $displayLines);
    }

    public function testChildrenKilledAtTheirCeilingAreChargedAndReachTheCostLimit(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $probeCommand->childBehaviourByCaseId = [
            'runaway.first' => AgentEvalToolsProbeCommand::CHILD_OUTLIVES_ITS_CEILING,
            'runaway.second' => AgentEvalToolsProbeCommand::CHILD_OUTLIVES_ITS_CEILING,
            'runaway.third' => AgentEvalToolsProbeCommand::CHILD_OUTLIVES_ITS_CEILING,
        ];
        $fixturePath = $this->writeFixture([
            ['id' => 'runaway.first', 'prompt' => 'loop', 'agentSpaceId' => 7, 'access' => 'read'],
            ['id' => 'runaway.second', 'prompt' => 'loop', 'agentSpaceId' => 7, 'access' => 'read'],
            ['id' => 'runaway.third', 'prompt' => 'loop', 'agentSpaceId' => 7, 'access' => 'read'],
        ]);
        $resultFile = $this->temporaryDirectory . '/runaway/result.json';

        $commandTester = $this->runProbeCommand($probeCommand, ['--fixture' => $fixturePath, '--parallel' => '2', '--no-prune' => true, '--result-file' => $resultFile, '--max-cost' => '0.5']);

        self::assertSame(Command::FAILURE, $commandTester->getStatusCode(), 'the killed cases failed');
        $resultDocument = json_decode((string)file_get_contents($resultFile), true);
        self::assertSame(
            [null, null, 'budgetReached'],
            array_map(static fn (array $caseRow): ?string => $caseRow['notApplicableReason'] ?? null, $resultDocument['cases']),
            'the first killed child is charged $1 and reaches the $0.50 limit: the queued third never starts'
        );
        self::assertSame(2, $resultDocument['metrics'][AgentEvalRunCosts::ROW_KEY]['chargedCases']);
        self::assertStringContainsString('Budget of 0.5 USD reached after 2 of 3 cases (measured $0.0000 + charged $2.0000)', $commandTester->getErrorOutput(), 'a charge is never called measured');
    }

    public function testARunThatNamesAnAccountRunsTheCasesWithoutASpaceAtAccountLevel(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $runnerServiceDouble = new AgentEvalRunnerServiceWithScriptedApplicabilityDouble();
        $probeCommand->runnerServiceDouble = $runnerServiceDouble;
        $probeCommand->ownShapeRowFields = ['passed' => true];
        $fixturePath = $this->writeFixture([
            ['id' => 'own.spaceless', 'prompt' => 'which tickets are open?', 'expect' => ['tool' => 'searchCatalog']],
        ]);
        $resultFile = $this->temporaryDirectory . '/account-level/result.json';

        $commandTester = $this->runProbeCommand($probeCommand, ['--fixture' => $fixturePath, '--parallel' => '1', '--no-save' => true, '--result-file' => $resultFile, '--accountId' => '40']);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        self::assertStringNotContainsString('SKIP', $commandTester->getDisplay(), 'an account-level run plans the case');
        self::assertSame([40], $runnerServiceDouble->fallbackAccountIdsOfChecks);
        $resultDocument = json_decode((string)file_get_contents($resultFile), true);
        self::assertSame([1, 1], [$resultDocument['total'], $resultDocument['passed']]);
    }

    public function testTheCasesOfAFixtureWhoseSkillIsNotRegisteredAreSkippedNotFailed(): void
    {
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, ['Catalog' => []]);
        $probeCommand = new AgentEvalToolsProbeCommand();
        $probeCommand->runnerServiceDouble = new AgentEvalRunnerServiceWithScriptedApplicabilityDouble();
        $probeCommand->ownShapeRowFields = ['passed' => false];
        $fixturePath = $this->writeFixture([
            ['id' => 'unbound.case', 'prompt' => 'search', 'agentSpaceId' => 7, 'expect' => ['tool' => 'searchCatalog']],
        ]);
        $resultFile = $this->temporaryDirectory . '/unbound/result.json';

        $commandTester = $this->runProbeCommand($probeCommand, ['--fixture' => $fixturePath, '--parallel' => '1', '--no-save' => true, '--result-file' => $resultFile]);

        self::assertStringContainsString(
            sprintf('  SKIP %-32s %s (%s)', 'unbound.case', AgentEvalToolsCommand::SKILL_NOT_REGISTERED_SKIP_REASON, 'Catalog.Search'),
            $commandTester->getDisplay()
        );
        $resultDocument = json_decode((string)file_get_contents($resultFile), true);
        self::assertSame(0, $resultDocument['total'], 'a skipped case is no row and no failure');
    }

    public function testTheRunInThisProcessReportsTheCasesThatDoNotApplyAndPrintsTheReport(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $runnerServiceDouble = new AgentEvalRunnerServiceWithScriptedApplicabilityDouble();
        $runnerServiceDouble->notApplicableDetailByCaseId = ['locked.case' => 'the space is locked'];
        $probeCommand->runnerServiceDouble = $runnerServiceDouble;
        $probeCommand->ownShapeRowFields = [
            'passed' => true,
            'performance' => ['modelCalls' => 4, 'ownerTurns' => 1, 'agentSeconds' => 12.0, 'secondsPerOwnerTurn' => [12.0]],
            'totalTokens' => 800,
            'costUsd' => 0.0123,
            'durationMs' => 1200,
        ];
        $fixturePath = $this->writeFixture([
            ['id' => 'own.case', 'prompt' => 'own', 'agentSpaceId' => 7, 'expect' => ['tool' => 'searchCatalog']],
            ['id' => 'locked.case', 'prompt' => 'locked', 'agentSpaceId' => 7, 'expect' => ['tool' => ['searchCatalog', 'listCatalog']]],
            ['id' => 'vision.case', 'prompt' => 'look', 'agentSpaceId' => 7, 'requiresVision' => true],
        ]);
        $resultFile = $this->temporaryDirectory . '/parent/result.json';

        $commandTester = $this->runProbeCommand($probeCommand, ['--fixture' => $fixturePath, '--parallel' => '1', '--no-save' => true, '--result-file' => $resultFile]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $resultDocument = json_decode((string)file_get_contents($resultFile), true);
        self::assertSame(
            ['skill' => 'Catalog.Search', 'case' => 'locked.case', 'tool' => 'searchCatalog|listCatalog', 'flavor' => 'call', 'agentSpaceId' => 7, 'passed' => null, 'outcome' => 'notApplicable', 'notApplicableReason' => 'ineligibleScope', 'notApplicableDetail' => 'the space is locked'],
            $resultDocument['cases'][1]
        );
        self::assertSame([1, 1, 1], [$resultDocument['total'], $resultDocument['passed'], $resultDocument['notApplicable']]);
        self::assertSame([null, null], $runnerServiceDouble->fallbackAgentSpaceIdsOfChecks, 'no scope option: the cases name their own');
        self::assertNull($probeCommand->suiteRunsServiceDouble->insertedAgentEvalSuiteRun, 'a run a parent reads keeps no record');

        $performanceRollUpLines = $this->buildSpeedLinesOfDocument($resultDocument);
        self::assertSame(
            array_merge([
                '',
                'Catalog.Search',
                sprintf('  N/A  %-32s %s', 'locked.case', 'the space is locked'),
                sprintf('  SKIP %-32s needs a vision-capable model; %s cannot see images', 'vision.case', 'the default model'),
                '',
                'Overall: 1/1 (100%) · 1 not applicable on their workspace (not counted)',
                'TOTAL cost of the run: $0.0123 = agent $0.0123 + decision model $0.0000 + simulated owner $0.0000 + judge $0.0000 + other $0.0000 (at least: 1 case(s) measured without the AI usage log, their decision-model and other costs are missing)',
                'Agent model cost (part of the total): $0.0123 · $0.0100/case · $0.0123/pass · 800 tok  ( — the agent only)',
                'Performance: 4.00 model calls/case · 1.00 owner turns/case · 12.0 s/owner turn (median 12.0, p90 12.0) · 12.0 s agent time/case',
            ], $performanceRollUpLines, ['']),
            explode("\n", $commandTester->getDisplay())
        );
    }

    public function testAJudgeOrDriverModelTheCatalogDoesNotKnowIsRefusedWithTheInvalidExitCodeBeforeAnyCaseRuns(): void
    {
        $fixturePath = $this->writeFixture([['id' => 'own.case', 'prompt' => 'own', 'agentSpaceId' => 7, 'expect' => ['tool' => 'searchCatalog']]]);
        foreach (['--judge-model', '--driver-model'] as $modelOptionName) {
            $probeCommand = new AgentEvalToolsProbeCommand();
            $resultFile = $this->temporaryDirectory . '/refused/result.json';

            $commandTester = $this->runProbeCommand($probeCommand, ['--fixture' => $fixturePath, '--judge' => true, $modelOptionName => 'ALIBABA.QWEN4_MAX.json', '--no-save' => true, '--result-file' => $resultFile]);

            self::assertSame(Command::INVALID, $commandTester->getStatusCode(), $modelOptionName);
            self::assertSame(
                $modelOptionName . ': ' . sprintf(AgentEvalJudgedRunService::UNKNOWN_MODEL_NAME_MESSAGE, 'ALIBABA.QWEN4_MAX.json'),
                trim($commandTester->getDisplay())
            );
            self::assertFileDoesNotExist($resultFile, 'no case ran');
            self::assertNull($probeCommand->suiteRunsServiceDouble->insertedAgentEvalSuiteRun);
        }
    }

    public function testAChildGetsTheCaseTheScopeOptionsAsGivenAndEveryOptionOfTheRun(): void
    {
        $probeCommand = new AgentEvalToolsProbeCommand();
        $input = new ArrayInput(['--agentSpaceId' => '7', '--ignore-budget' => true], $probeCommand->getDefinition());
        $agentEvalSuiteTask = AgentEvalSuiteTask::newInstance();
        $agentEvalSuiteTask->caseId = 'catalog.compare';
        $agentEvalSuiteTask->fixturePath = '/fixtures/Tools/Catalog.Search.json';
        $runSettings = AgentEvalToolsRunSettings::newInstance();
        $runSettings->modelName = 'VENDOR.MODEL';
        $runSettings->ownerDeviceSurface = OwnerDevice::SURFACES[0];
        $runSettings->flavor = AgentEvalSuiteTask::FLAVOR_JUDGE;
        $runSettings->judgeModelName = 'VENDOR.JUDGE';
        $runSettings->driverModelName = 'VENDOR.DRIVER';
        $runSettings->includeAsyncOnlyCases = true;
        $runSettings->persistConversations = true;
        $runSettings->evalArms = ['decision-model' => 'off', 'store-snapshot' => 'on'];
        $runSettings->agentEvalArms = AgentEvalArms::newInstance();

        self::assertSame(
            [
                'php', '-d', 'memory_limit=2G', DDDService::instance()->getRootDir() . '/bin/console', 'app:agent:eval-tools',
                '--case=catalog.compare', '--json', '--no-save', '--fixture=/fixtures/Tools/Catalog.Search.json',
                '--agentSpaceId=7', '--model=VENDOR.MODEL', '--owner-device=' . OwnerDevice::SURFACES[0],
                '--judge', '--judge-model=VENDOR.JUDGE', '--driver-model=VENDOR.DRIVER',
                '--ignore-budget', '--include-async', '--persist-conversations', '--decision-model=off', '--store-snapshot',
            ],
            $probeCommand->buildChildProcessArgumentsOfTask($agentEvalSuiteTask, $input, $runSettings)
        );

        $runSettings->persistConversations = false;
        $runSettings->flavor = AgentEvalSuiteTask::FLAVOR_CALL;
        $runSettings->evalArms = [];
        $childArguments = $probeCommand->buildChildProcessArgumentsOfTask($agentEvalSuiteTask, new ArrayInput([], $probeCommand->getDefinition()), $runSettings);
        self::assertSame('--transient', $childArguments[array_key_last($childArguments)]);
        self::assertNotContains('--judge', $childArguments);
        self::assertNotContains('--ignore-budget', $childArguments);
        self::assertSame([], preg_grep('/^--repetition=/', $childArguments), 'a run without --repeat names no repetition');

        $runSettings->repeat = 3;
        $childArguments = $probeCommand->buildChildProcessArgumentsOfTask($agentEvalSuiteTask->buildRepetition(2), new ArrayInput([], $probeCommand->getDefinition()), $runSettings);
        self::assertContains('--repetition=2', $childArguments, 'a repeated case tells its child the repetition: it names the case\'s workspace');
    }

    public function testARunWithACaseFilterRunsInThisProcessAndARepeatedOneInChildProcesses(): void
    {
        $runSettings = AgentEvalToolsRunSettings::newInstance();
        $runSettings->parallel = 10;
        self::assertTrue($runSettings->runsInChildProcesses(), 'the default: every case in a child of its own');
        $runSettings->caseFilter = 'a';
        self::assertFalse($runSettings->runsInChildProcesses(), 'a child process itself runs one case in its process');
        $runSettings->caseFilter = 'a,b';
        self::assertTrue($runSettings->runsInChildProcesses(), 'a list of cases runs in children like a whole fixture');
        $runSettings->caseFilter = 'a';
        $runSettings->repeat = 3;
        self::assertTrue($runSettings->runsInChildProcesses(), 'each repetition is a child of its own, also for one case');
        $runSettings->repeat = 1;
        $runSettings->caseFilter = null;
        $runSettings->parallel = 1;
        self::assertFalse($runSettings->runsInChildProcesses());

        $agentEvalSuiteTask = AgentEvalSuiteTask::newInstance();
        $agentEvalSuiteTask->taskId = 'default|call|tools|a';
        $repeatedTask = $agentEvalSuiteTask->buildRepetition(2);
        self::assertSame('default|call|tools|a#2', $repeatedTask->taskId, 'the runs of one case are told apart');
        self::assertSame('a.rep2.json', DDDService::instance()->getService(AgentEvalResultFilesService::class)->getCaseFileNameOfToolsRun('a', $repeatedTask->repetition));
    }

    /**
     * The speed lines of the report: the performance roll-up's own two lines (their format is the roll-up's), each with
     * a capital first letter.
     *
     * @param array<string, mixed> $resultDocument
     * @return string[]
     */
    protected function buildSpeedLinesOfDocument(array $resultDocument): array
    {
        return array_map('ucfirst', AgentEvalRunSummary::fromArray($resultDocument)->performanceRollUp->buildSpeedKpiLines());
    }

    /**
     * The repetitions of the summary's rows, in ascending order (the rows are in the order the children finished).
     *
     * @param array<int, array<string, mixed>> $summaryCaseRows
     * @return int[]
     */
    protected function sortedRepetitionsOf(array $summaryCaseRows): array
    {
        $repetitions = array_map('intval', array_column($summaryCaseRows, 'repetition'));
        sort($repetitions);
        return $repetitions;
    }

    /**
     * Writes a fixture of the skill `Catalog.Search` with `$caseObjects` into the temporary folder.
     *
     * @param array<int, array<string, mixed>> $caseObjects
     */
    protected function writeFixture(array $caseObjects): string
    {
        return $this->writeTemporaryJsonFile('fixtures/Catalog.Search.json', ['skill' => 'Catalog.Search', 'cases' => $caseObjects]);
    }

    /**
     * @param array<string, mixed> $document
     */
    protected function writeTemporaryJsonFile(string $relativePath, array $document): string
    {
        $filePath = $this->temporaryDirectory . '/' . $relativePath;
        $this->writeTemporaryFile($filePath, (string)json_encode($document, AgentEvalResultFilesService::JSON_FLAGS));
        return $filePath;
    }

    /**
     * @param array<string, mixed> $commandInput
     */
    protected function runProbeCommand(AgentEvalToolsProbeCommand $probeCommand, array $commandInput): CommandTester
    {
        $commandTester = new CommandTester($probeCommand);
        $commandTester->execute($commandInput, ['capture_stderr_separately' => true]);
        return $commandTester;
    }

    public function testARunWithoutModelJudgesVisionByTheAgentsDefaultModel(): void
    {
        $agentEvalToolsProbeCommand = new AgentEvalToolsProbeCommand();
        $agentEvalToolsProbeCommand->usesScriptedDefaultAgentModel = false;
        $defaultAgentModelName = $agentEvalToolsProbeCommand->findDefaultAgentModelNameOfARunWithoutModel();
        self::assertNotNull($defaultAgentModelName, 'the agent egress declares a default model');
        /** @var AIModelsService $aIModelsService */
        $aIModelsService = DDDService::instance()->getService(AIModelsService::class);
        self::assertSame(
            $aIModelsService->getAIModelByName($defaultAgentModelName)?->hasVisionCapabilities === true,
            $agentEvalToolsProbeCommand->canTheModelOfARunWithoutModelSeeImages()
        );
    }
}
