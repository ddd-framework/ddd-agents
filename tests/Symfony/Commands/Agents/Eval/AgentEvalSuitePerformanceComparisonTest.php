<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Eval;

use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRowsByRun;
use DDD\Domain\AI\Entities\Evals\AgentEvalFixture;
use DDD\Domain\AI\Entities\Evals\AgentEvalFixtures;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteRecord;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRunState;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The suite runs each case in a child process of its own, so a child never sees the other case of a comparison
 * (`expect.performance.lowerThanCase`): the suite applies the comparisons once all rows of a run are in, on the means
 * over the repetitions of `--repeat`, prints them in the report and fails the case (and with it the suite) when a figure
 * is not lower.
 */
class AgentEvalSuitePerformanceComparisonTest extends IntegrationTestCase
{
    protected string $suiteDirectory = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->suiteDirectory = sys_get_temp_dir() . '/agent-eval-suite-comparison-' . uniqid();
        mkdir($this->suiteDirectory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->suiteDirectory . '/*/*') ?: [] as $writtenFile) {
            unlink($writtenFile);
        }
        foreach (glob($this->suiteDirectory . '/*') ?: [] as $writtenEntry) {
            is_dir($writtenEntry) ? rmdir($writtenEntry) : unlink($writtenEntry);
        }
        rmdir($this->suiteDirectory);
        parent::tearDown();
    }

    public function testACaseThatMustBeLowerFailsTheSuiteWhenItsMeanIsNot(): void
    {
        // one repetition of `cost` is below `speed`, the mean of both is not
        $agentEvalSuiteRecord = $this->runComparisonOverRows([['cost', 0.2], ['cost', 0.5], ['speed', 0.3], ['speed', 0.3]]);

        $agentEvalSuiteRecordRun = $agentEvalSuiteRecord->runs->getElements()[0];
        self::assertSame(['cost < speed: modelCostUsd 0.35 < 0.3 (runs 2/2) NOT LOWER'], $agentEvalSuiteRecordRun->performanceComparisonLines);
        self::assertSame(2, $agentEvalSuiteRecordRun->runSummary->passed, 'both rows of `cost` fail, both of `speed` pass');
        self::assertFalse($agentEvalSuiteRecord->isSuccessful());
        foreach ($agentEvalSuiteRecordRun->runSummary->caseRows->getElements() as $agentEvalCaseRow) {
            if ($agentEvalCaseRow->getCaseId() === 'cost') {
                self::assertContains('performance: modelCostUsd is 0.35, not lower than 0.3 of speed', $agentEvalCaseRow->getValue('failures'));
            }
        }
        self::assertSame(['cost < speed: modelCostUsd 0.35 < 0.3 (runs 2/2) NOT LOWER'], $agentEvalSuiteRecordRun->toArray()['performanceComparisons']);

        $bufferedOutput = new BufferedOutput();
        (new AgentEvalSuiteProbeCommand('app:agent:eval-suite'))->exposeWriteReport($bufferedOutput, $agentEvalSuiteRecord, $this->suiteDirectory);
        $reportText = $bufferedOutput->fetch();
        self::assertStringContainsString('comparisons between cases (lowerThanCase, means over the runs):', $reportText);
        self::assertStringContainsString('cost < speed: modelCostUsd 0.35 < 0.3 (runs 2/2) NOT LOWER', $reportText);
        self::assertStringContainsString('Verdict: correctness FAILED', $reportText);
    }

    public function testACaseThatIsLowerPassesAndTheComparisonIsPrinted(): void
    {
        $agentEvalSuiteRecord = $this->runComparisonOverRows([['cost', 0.1], ['cost', 0.2], ['speed', 0.3]]);

        $agentEvalSuiteRecordRun = $agentEvalSuiteRecord->runs->getElements()[0];
        self::assertSame(['cost < speed: modelCostUsd 0.15 < 0.3 (runs 2/1) ok'], $agentEvalSuiteRecordRun->performanceComparisonLines);
        self::assertSame(3, $agentEvalSuiteRecordRun->runSummary->passed);
        self::assertTrue($agentEvalSuiteRecord->isSuccessful());
    }

    /**
     * Runs the suite's end-of-run step over rows of one run (one model in one flavor), as the children left them.
     *
     * @param array<int, array{0: string, 1: float}> $caseCosts case id and `modelCostUsd` per row
     */
    protected function runComparisonOverRows(array $caseCosts): AgentEvalSuiteRecord
    {
        $agentEvalSuiteProbeCommand = new AgentEvalSuiteProbeCommand('app:agent:eval-suite');
        $agentEvalFixtures = AgentEvalFixtures::newInstance();
        $comparedFixture = $this->buildComparedFixture();
        $agentEvalFixtures->add($comparedFixture);
        $agentEvalSuiteProbeCommand->exposeRememberFixturesOfToolsSuite($agentEvalFixtures);
        $agentEvalSuiteRunState = (new ReflectionClass(AgentEvalSuiteRunState::class))->newInstanceWithoutConstructor();
        $agentEvalSuiteRunState->rowsByRun = AgentEvalCaseRowsByRun::newInstance();
        $agentEvalSuiteRunState->suiteDirectory = $this->suiteDirectory;
        $agentEvalSuiteRunState->arms = [];
        $repetitionsByCaseId = [];
        foreach ($caseCosts as [$caseId, $modelCostUsd]) {
            $repetitionsByCaseId[$caseId] = ($repetitionsByCaseId[$caseId] ?? 0) + 1;
            $repeatedTask = $this->buildTask($caseId)->buildRepetition($repetitionsByCaseId[$caseId]);
            $agentEvalCaseRow = AgentEvalCaseRow::fromArray(['suite' => 'tools', 'case' => $caseId, 'passed' => true, 'performance' => ['modelCostUsd' => $modelCostUsd]]);
            $agentEvalSuiteRunState->rowsByRun->addRowOfTask($repeatedTask, $agentEvalCaseRow);
        }
        $agentEvalSuiteRecordRuns = $agentEvalSuiteProbeCommand->exposeBuildRecordRuns(new ArrayInput([], $agentEvalSuiteProbeCommand->getDefinition()), $agentEvalSuiteRunState);
        return AgentEvalSuiteRecord::forFinishedRun(1763251200, 60, false, AgentEvalSuiteOutputScenarios::buildFixedEffortRunSettings(), AgentEvalSuiteOutputScenarios::buildPlanWithLanesAndWaves(), null, null, $agentEvalSuiteRecordRuns);
    }

    protected function buildComparedFixture(): AgentEvalFixture
    {
        return AgentEvalFixture::fromDecodedFile('/fixtures/Pictures.json', ['skill' => 'Agent.ImageGeneration', 'cases' => [
            ['id' => 'cost', 'prompt' => 'Three pictures', 'expect' => ['performance' => ['lowerThanCase' => ['case' => 'speed', 'figures' => ['modelCostUsd']]]]],
            ['id' => 'speed', 'prompt' => 'Three pictures'],
        ]]);
    }

    protected function buildTask(string $caseId): AgentEvalSuiteTask
    {
        $agentEvalSuiteTask = AgentEvalSuiteTask::newInstance();
        $agentEvalSuiteTask->taskId = 'tools|' . $caseId;
        $agentEvalSuiteTask->suite = 'tools';
        $agentEvalSuiteTask->caseId = $caseId;
        $agentEvalSuiteTask->fixturePath = '/fixtures/Pictures.json';
        $agentEvalSuiteTask->modelName = 'm-one';
        return $agentEvalSuiteTask;
    }
}
