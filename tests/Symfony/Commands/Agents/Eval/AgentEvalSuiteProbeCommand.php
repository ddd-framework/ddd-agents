<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Eval;

use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalFixtures;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuitePlanSummary;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteRecord;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteRecordRuns;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteRecordSettings;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalSuiteRunProgress;
use DDD\Symfony\Commands\Agents\AgentEvalSuiteCommand;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRunState;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The suite command of the module as a test drives it: with a child script set, every case runs that script in
 * place of the console (`php <script> <command name> <arguments>`); the protected steps the tests pin are reachable
 * from outside.
 */
class AgentEvalSuiteProbeCommand extends AgentEvalSuiteCommand
{
    /** @var string|null The script a child runs in place of the console; null = the console */
    public ?string $childScriptPath = null;

    /** @var bool|null The operator's answer to the cost estimate; null = the command's own question */
    public ?bool $scriptedEstimateAnswer = null;

    /** @var int|null How often the run slot had been asked for when the operator answered; null = never asked */
    public ?int $runSlotOpenAttemptsWhenAsked = null;

    protected function confirmJudgedRunEstimate(InputInterface $input, OutputInterface $output, int $judgedCaseCount, ?float $maxCostInUSD): bool
    {
        if ($this->scriptedEstimateAnswer === null) {
            return parent::confirmJudgedRunEstimate($input, $output, $judgedCaseCount, $maxCostInUSD);
        }
        $agentEvalSuiteRunJobsService = $this->getRunJobsService();
        $this->runSlotOpenAttemptsWhenAsked = $agentEvalSuiteRunJobsService instanceof AgentEvalSuiteRunJobsServiceWithTakenSlotDouble
            ? $agentEvalSuiteRunJobsService->openAttempts
            : 0;
        return $this->scriptedEstimateAnswer;
    }

    protected function buildChildConsoleCommandLine(string $commandName): array
    {
        if ($this->childScriptPath === null) {
            return parent::buildChildConsoleCommandLine($commandName);
        }
        return [PHP_BINARY, $this->childScriptPath, $commandName];
    }

    /**
     * @param string[] $evalArms
     * @return string[]
     */
    public function exposeBuildProcessArguments(AgentEvalSuiteTask $agentEvalSuiteTask, InputInterface $input, string $resultFile, array $evalArms): array
    {
        return $this->buildProcessArguments($agentEvalSuiteTask, $input, $resultFile, $evalArms);
    }

    public function exposeWritePlan(OutputInterface $output, AgentEvalSuitePlanSummary $agentEvalSuitePlanSummary, AgentEvalSuiteRecordSettings $agentEvalSuiteRecordSettings): void
    {
        $this->writePlan($output, $agentEvalSuitePlanSummary, $agentEvalSuiteRecordSettings);
    }

    public function exposeWriteReport(OutputInterface $output, AgentEvalSuiteRecord $agentEvalSuiteRecord, string $suiteDirectory): void
    {
        $this->writeReport($output, $agentEvalSuiteRecord, $suiteDirectory);
    }

    public function exposeWriteFinishedCaseLines(OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState, AgentEvalSuiteTask $agentEvalSuiteTask, AgentEvalCaseRow $agentEvalCaseRow): void
    {
        $this->writeFinishedCaseLines($output, $agentEvalSuiteRunState, $agentEvalSuiteTask, $agentEvalCaseRow);
    }

    /** @return string[] */
    public function exposeRetriedInfrastructureErrors(): array
    {
        return $this->getRetriedInfrastructureErrors();
    }

    /** The state of a run whose cases started (a stop signal is counted from now on). */
    public function markCasesStarted(): void
    {
        $this->casesStarted = true;
    }

    /** A stop asked for before the run's first loop (as a signal while the cases start would). */
    public function requestStopBeforeTheRun(): void
    {
        $this->stopSignalCount = 1;
    }

    public function exposeRememberFixturesOfToolsSuite(AgentEvalFixtures $agentEvalFixtures): void
    {
        $this->rememberFixturesOfToolsSuite($agentEvalFixtures);
    }

    public function exposeBuildRecordRuns(InputInterface $input, AgentEvalSuiteRunState $agentEvalSuiteRunState): AgentEvalSuiteRecordRuns
    {
        return $this->buildRecordRuns($input, $agentEvalSuiteRunState, null);
    }

    public function exposeCollectFinishedCases(InputInterface $input, OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        $this->collectFinishedCases($input, $output, $agentEvalSuiteRunState);
    }

    public function exposeBuildLiveRunProgress(AgentEvalSuiteRunState $agentEvalSuiteRunState): AgentEvalSuiteRunProgress
    {
        return $this->buildLiveRunProgress($agentEvalSuiteRunState, 'RUNNING');
    }

    public function exposeDescribeStopRequest(int $droppedCaseCount): string
    {
        return $this->describeStopRequest($droppedCaseCount);
    }
}
