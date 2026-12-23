<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One case run a selection names exactly: the case of a suite on a model in a flavor. A follow-up selection (the rest
 * of a stopped run, a repeat, one case) lists its case runs; a selection without such a list takes every case run its
 * filters plan ({@see AgentEvalRunSelection}).
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalRunSelectedCaseRun extends ValueObject
{
    /** @var string The suite of the case (a suite name of `AI.evalSuite.suites`) */
    public string $suite = '';

    /** @var string The case id of the fixture */
    public string $caseId = '';

    /** @var string|null The agent model; null = the conversation's default model */
    public ?string $modelName = null;

    /** @var string The flavor: `call` or `judge` */
    public string $flavor = AgentEvalSuiteTask::FLAVOR_CALL;

    /**
     * The case run of one suite, case, model and flavor. A model name that is empty or the suite's default label
     * (`default`) is the default model (null).
     */
    public static function forCaseRun(string $suite, string $caseId, ?string $modelName, string $flavor): static
    {
        $agentEvalRunSelectedCaseRun = new static();
        $agentEvalRunSelectedCaseRun->suite = trim($suite);
        $agentEvalRunSelectedCaseRun->caseId = trim($caseId);
        $agentEvalRunSelectedCaseRun->modelName = static::normalizeModelName($modelName);
        $agentEvalRunSelectedCaseRun->flavor = trim($flavor);
        return $agentEvalRunSelectedCaseRun;
    }

    /** The case run a planned task stands for. */
    public static function forTask(AgentEvalSuiteTask $agentEvalSuiteTask): static
    {
        return static::forCaseRun($agentEvalSuiteTask->suite, $agentEvalSuiteTask->caseId, $agentEvalSuiteTask->modelName, $agentEvalSuiteTask->flavor);
    }

    /** A model name as a selection keeps it: null for the default model (empty, or the label `default`). */
    public static function normalizeModelName(?string $modelName): ?string
    {
        $trimmedModelName = trim((string)$modelName);
        return $trimmedModelName === '' || $trimmedModelName === AgentEvalRunSelection::DEFAULT_MODEL_LABEL ? null : $trimmedModelName;
    }

    /** `<suite>|<case>|<model or empty>|<flavor>`: the identity of the case run (the key of the set, the signature's part). */
    public function getCaseRunKey(): string
    {
        return $this->suite . '|' . $this->caseId . '|' . ($this->modelName ?? '') . '|' . $this->flavor;
    }

    /** Whether the planned task is this case run (a repetition of it included). */
    public function matchesTask(AgentEvalSuiteTask $agentEvalSuiteTask): bool
    {
        return static::forTask($agentEvalSuiteTask)->getCaseRunKey() === $this->getCaseRunKey();
    }

    /** Content-keyed: one case run is in a set once. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->getCaseRunKey());
    }
}
