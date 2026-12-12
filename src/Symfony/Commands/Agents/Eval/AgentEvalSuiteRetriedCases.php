<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents\Eval;

use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRows;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTasks;
use DDD\Domain\Base\Entities\ObjectSet;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The cases of a suite run that run once more after an infrastructure error ({@see AgentEvalSuiteRetriedCase}), one
 * per task id: a case is retried at most once.
 *
 * A plain object of one command run; no container service.
 *
 * @property AgentEvalSuiteRetriedCase[] $elements
 * @method AgentEvalSuiteRetriedCase[] getElements()
 * @method AgentEvalSuiteRetriedCase|null first()
 * @method AgentEvalSuiteRetriedCase|null getByUniqueKey(string $uniqueKey)
 * @phpstan-consistent-constructor
 */
#[Exclude]
class AgentEvalSuiteRetriedCases extends ObjectSet
{
    /** The retry of task `$taskId`; null when the task was not retried. */
    public function getByTaskId(string $taskId): ?AgentEvalSuiteRetriedCase
    {
        return $this->getByUniqueKey(AgentEvalSuiteRetriedCase::uniqueKeyOfTaskId($taskId));
    }

    /**
     * The first attempts whose second attempt has not finished yet (its task is still queued or running): paid, but in
     * no row of the run yet, so the cost limit adds them.
     */
    public function buildFirstAttemptRowsOfPendingTasks(AgentEvalSuiteTasks $pendingTasks): AgentEvalCaseRows
    {
        $firstAttemptRows = AgentEvalCaseRows::newInstance();
        foreach ($this->getElements() as $agentEvalSuiteRetriedCase) {
            if ($pendingTasks->hasTaskId($agentEvalSuiteRetriedCase->taskId)) {
                $firstAttemptRow = $agentEvalSuiteRetriedCase->firstAttemptRow;
                $firstAttemptRows->add($firstAttemptRow);
            }
        }
        return $firstAttemptRows;
    }
}
