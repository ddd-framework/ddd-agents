<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The case runs a selection names exactly ({@see AgentEvalRunSelectedCaseRun}), each once (keyed by its content).
 *
 * @property AgentEvalRunSelectedCaseRun[] $elements
 * @method AgentEvalRunSelectedCaseRun[] getElements()
 * @method AgentEvalRunSelectedCaseRun|null first()
 * @method AgentEvalRunSelectedCaseRun|null getByUniqueKey(string $uniqueKey)
 * @phpstan-consistent-constructor
 */
class AgentEvalRunSelectedCaseRuns extends ObjectSet
{
    /** Whether the planned task is one of the case runs. */
    public function containsTask(AgentEvalSuiteTask $agentEvalSuiteTask): bool
    {
        return $this->getByUniqueKey(AgentEvalRunSelectedCaseRun::forTask($agentEvalSuiteTask)->uniqueKey()) !== null;
    }

    /**
     * The case-run keys in byte order (the canonical form a selection's signature hashes).
     *
     * @return string[]
     */
    public function getSortedCaseRunKeys(): array
    {
        $caseRunKeys = [];
        foreach ($this->getElements() as $agentEvalRunSelectedCaseRun) {
            $caseRunKeys[] = $agentEvalRunSelectedCaseRun->getCaseRunKey();
        }
        sort($caseRunKeys, SORT_STRING);
        return $caseRunKeys;
    }

    /**
     * The case ids of the case runs, each once, in their order.
     *
     * @return string[]
     */
    public function getCaseIds(): array
    {
        $caseIds = [];
        foreach ($this->getElements() as $agentEvalRunSelectedCaseRun) {
            $caseIds[$agentEvalRunSelectedCaseRun->caseId] = true;
        }
        return array_map('strval', array_keys($caseIds));
    }
}
