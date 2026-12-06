<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Eval;

use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Services\Eval\AgentEvalJudgedRunService;
use DDD\Domain\AI\Services\Eval\AgentEvalRunnerService;
use DDD\Symfony\Commands\Agents\AgentEvalToolsCommand;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalToolsCaseRun;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalToolsRunSettings;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The tools evaluation whose runner and judged run are the test's doubles: the judged run of one case can be run on
 * its own ({@see runJudgedCaseOfTest()}), without a model and without a database.
 */
class AgentEvalToolsJudgedStateCheckProbeCommand extends AgentEvalToolsCommand
{
    public function __construct(
        public AgentEvalRunnerService $runnerServiceDouble,
        public AgentEvalJudgedRunService $judgedRunServiceDouble
    ) {
        parent::__construct('app:agent:eval-tools');
    }

    /** The judged run of one case, as the command runs it */
    public function runJudgedCaseOfTest(AgentEvalToolsRunSettings $runSettings, AgentEvalToolsCaseRun $agentEvalToolsCaseRun, OutputInterface $output): AgentEvalCaseRow
    {
        return $this->runJudgedCase($runSettings, $agentEvalToolsCaseRun, $output);
    }

    protected function getRunnerService(): AgentEvalRunnerService
    {
        return $this->runnerServiceDouble;
    }

    protected function getJudgedRunService(): AgentEvalJudgedRunService
    {
        return $this->judgedRunServiceDouble;
    }
}
