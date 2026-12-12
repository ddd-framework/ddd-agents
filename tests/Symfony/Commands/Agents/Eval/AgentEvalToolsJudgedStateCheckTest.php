<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Eval;

use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalFixture;
use DDD\Domain\AI\Entities\Evals\AgentEvalJudgedRunOptions;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalToolsCaseRun;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalToolsRunSettings;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * `expect.stateAfterRun` in the judged flavor: the whole check runs (the read and the field checks, not the cleanup
 * alone), and a missed field fails the row although the judge passed the run. A record reference that does not resolve
 * fails the case before the agent runs, never a not-applicable row.
 */
class AgentEvalToolsJudgedStateCheckTest extends IntegrationTestCase
{
    protected function buildCaseRun(): AgentEvalToolsCaseRun
    {
        $agentEvalCase = AgentEvalCase::fromArray([
            'id' => 'entries.archive',
            'prompt' => 'Archive the entry "Spring".',
            'tool' => 'archiveEntry',
            'expect' => [
                'tool' => 'archiveEntry',
                'stateAfterRun' => [
                    'readTool' => 'getEntry',
                    'args' => ['entryId' => 7],
                    'fields' => ['status' => ['equals' => 'ARCHIVED']],
                ],
            ],
        ]);
        $agentEvalFixture = AgentEvalFixture::fromDecodedFile('entries.json', ['skill' => 'Catalog.Entries', 'cases' => [$agentEvalCase->toArray()]]);
        $agentEvalToolsCaseRun = AgentEvalToolsCaseRun::forCaseOfFixture($agentEvalCase, $agentEvalFixture, null, AgentEvalJudgedRunOptions::forArms());
        $agentEvalToolsCaseRun->markRunStarted();
        return $agentEvalToolsCaseRun;
    }

    protected function buildRunSettings(): AgentEvalToolsRunSettings
    {
        $runSettings = new AgentEvalToolsRunSettings();
        $runSettings->flavor = AgentEvalSuiteTask::FLAVOR_JUDGE;
        return $runSettings;
    }

    public function testTheJudgedFlavorRunsTheWholeStateCheckAndAMissedFieldFailsThePassedRun(): void
    {
        $runnerServiceDouble = new AgentEvalRunnerServiceWithScriptedStateCheckDouble();
        $runnerServiceDouble->scriptedStateAfterRunFailures = ['status: expected "ARCHIVED", got "ACTIVE"'];
        $judgedRunServiceDouble = new AgentEvalJudgedRunServiceWithPassingVerdictDouble();
        $probeCommand = new AgentEvalToolsJudgedStateCheckProbeCommand($runnerServiceDouble, $judgedRunServiceDouble);
        $bufferedOutput = new BufferedOutput();

        $agentEvalCaseRow = $probeCommand->runJudgedCaseOfTest($this->buildRunSettings(), $this->buildCaseRun(), $bufferedOutput);

        self::assertSame(1, $judgedRunServiceDouble->simRuns);
        self::assertCount(1, $runnerServiceDouble->evaluatedStateAfterRunChecks);
        self::assertTrue($runnerServiceDouble->evaluatedStateAfterRunChecks[0]->hasRead(), 'the read and the field checks run, not the cleanup alone');
        self::assertSame('judge', $agentEvalCaseRow->getValue('flavor'));
        self::assertFalse($agentEvalCaseRow->isPassed(), 'the judge passed the run, the state check did not');
        self::assertSame(['status: expected "ARCHIVED", got "ACTIVE"'], $agentEvalCaseRow->getValue('failures'));
        self::assertStringContainsString('status: expected "ARCHIVED", got "ACTIVE"', $bufferedOutput->fetch());
    }

    public function testAMatchingStateKeepsTheJudgesPass(): void
    {
        $runnerServiceDouble = new AgentEvalRunnerServiceWithScriptedStateCheckDouble();
        $probeCommand = new AgentEvalToolsJudgedStateCheckProbeCommand($runnerServiceDouble, new AgentEvalJudgedRunServiceWithPassingVerdictDouble());

        $agentEvalCaseRow = $probeCommand->runJudgedCaseOfTest($this->buildRunSettings(), $this->buildCaseRun(), new BufferedOutput());

        self::assertCount(1, $runnerServiceDouble->evaluatedStateAfterRunChecks);
        self::assertTrue($agentEvalCaseRow->isPassed());
        self::assertSame([], $agentEvalCaseRow->getValue('failures'));
    }

    public function testARecordReferenceThatDoesNotResolveFailsTheCaseInsteadOfMakingItNotApplicable(): void
    {
        $runnerServiceDouble = new AgentEvalRunnerServiceWithScriptedStateCheckDouble();
        $runnerServiceDouble->resolvesRecordReferencesThroughTheRunner = true;
        $judgedRunServiceDouble = new AgentEvalJudgedRunServiceWithPassingVerdictDouble();
        $probeCommand = new AgentEvalToolsJudgedStateCheckProbeCommand($runnerServiceDouble, $judgedRunServiceDouble);
        $agentEvalCase = AgentEvalCase::fromArray(['id' => 'entries.gone', 'prompt' => 'Archive entry {{ref:entry:Gone}}.', 'tool' => 'archiveEntry']);
        $agentEvalFixture = AgentEvalFixture::fromDecodedFile('entries.json', ['skill' => 'Catalog.Entries', 'cases' => [$agentEvalCase->toArray()]]);
        $agentEvalToolsCaseRun = AgentEvalToolsCaseRun::forCaseOfFixture($agentEvalCase, $agentEvalFixture, null, AgentEvalJudgedRunOptions::forArms());
        $agentEvalToolsCaseRun->markRunStarted();
        $bufferedOutput = new BufferedOutput();

        // the module's hooks resolve no record kind: the reference does not resolve
        $agentEvalCaseRow = $probeCommand->runJudgedCaseOfTest($this->buildRunSettings(), $agentEvalToolsCaseRun, $bufferedOutput);

        self::assertSame(0, $judgedRunServiceDouble->simRuns, 'the agent is not run');
        self::assertFalse($agentEvalCaseRow->isNotApplicable());
        self::assertTrue($agentEvalCaseRow->isFailed());
        self::assertStringContainsString('record reference {{ref:entry:Gone}} does not resolve', (string)$agentEvalCaseRow->getError());
        self::assertStringContainsString('{{ref:entry:Gone}}', $bufferedOutput->fetch());
    }
}
